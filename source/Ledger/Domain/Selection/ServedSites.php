<?php

/**
 * mihratsiia: versioned migrations for wordpress plugins and themes
 * Copyright (C) 2026  polunich
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Selection;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * the sites of a selection this process serves, and the refusals of the others.
 * a process loads the plugins and theme of the site its request is for,
 * and a switch to another site switches no code,
 * so a site migration runs in a process of its own site. the site this process
 * is creating is the one exception: no process of its own served it yet
 */
final readonly class ServedSites
{
    /**
     * a site another process serves, the one of that site
     */
    public const string OTHER_SITE = Area::NAMESPACE_NAME
        . '/site served by another process';

    /**
     * @param list<SiteId> $siteIds in the order of the selection
     * @param list<Refusal> $refusals
     */
    private function __construct(
        public array $siteIds,
        public array $refusals,
    ) {}

    /**
     * this process's own site out of every site;
     * a site named that is none of the network or is another site is refused,
     * but the site this process is creating
     *
     * @param SiteId|null $newSiteId the site this process is creating,
     *                               null where it creates none
     */
    public static function of(
        Selection $selection,
        Sites $sites,
        Networks $networks,
        ?SiteId $newSiteId = null,
    ): self {
        if (null === $selection->sites) {
            return new self([$sites->ownId()], []);
        }

        $siteIds  = [];
        $refusals = [];

        foreach ($selection->sites as $siteId) {
            if (! $networks->isOwnOf($siteId)) {
                $refusals[] = new Refusal(
                    Target::site($siteId)->label(),
                    new Reason(
                        UnreachedException::SITE_NOT_FOUND,
                        ['site' => $siteId->value],
                    ),
                );

                continue;
            }

            if (
                ! self::serves($sites, $siteId)
                && true !== $newSiteId?->equals($siteId)
            ) {
                $refusals[] = new Refusal(
                    Target::site($siteId)->label(),
                    new Reason(self::OTHER_SITE),
                    [TargetKind::Site],
                );

                continue;
            }

            $siteIds[] = $siteId;
        }

        return new self($siteIds, $refusals);
    }

    /**
     * whether this process serves the site: its own
     */
    public static function serves(Sites $sites, SiteId $siteId): bool
    {
        return $sites->ownId()->equals($siteId);
    }
}
