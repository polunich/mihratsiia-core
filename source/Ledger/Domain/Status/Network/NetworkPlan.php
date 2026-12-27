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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network;

use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * what a job over the installation and the network alone does where:
 * the sites it calls and the extensions it takes on each. the two targets
 * belong to no site, and a process loads the code of one, so each extension
 * is taken on a site that registers it. a plan of no site has nothing to do
 *
 * @internal
 */
final readonly class NetworkPlan
{
    /**
     * @var array<int, non-empty-list<ExtensionId>> by the id of each site,
     *                                              the lowest first,
     *                                              each extension once,
     *                                              in the order of the ids
     */
    public array $extensionsBySite;

    /**
     * @param array<int, list<ExtensionId>> $extensionsBySite by the id
     *                                                        of each site
     *
     * @throws InvalidArgumentException when a site takes no extension,
     *                                  or a number is the id of no site
     */
    public function __construct(array $extensionsBySite)
    {
        $ordered = [];

        foreach ($extensionsBySite as $siteId => $extensions) {
            $byId = [];

            foreach ($extensions as $extension) {
                $byId[$extension->value] = $extension;
            }

            if ([] === $byId) {
                throw new InvalidArgumentException(
                    sprintf('the plan takes no extension on the site %d', $siteId),
                );
            }

            // the ids in the order of their bytes, as the ledger sorts them
            ksort($byId, SORT_STRING);

            $ordered[new SiteId($siteId)->value] = array_values($byId);
        }

        ksort($ordered);

        $this->extensionsBySite = $ordered;
    }

    /**
     * the filter that keeps the sites of the plan, none where it has none
     */
    public function siteFilter(): Filter
    {
        return Filter::where(
            SiteFields::id(),
            Comparison::In,
            array_keys($this->extensionsBySite),
        );
    }

    /**
     * @return non-empty-list<ExtensionId> the extensions the plan takes
     *                                     on the site
     *
     * @throws LogicException when the site is none of the plan
     */
    public function extensionsOn(SiteId $siteId): array
    {
        if (! isset($this->extensionsBySite[$siteId->value])) {
            throw new LogicException(
                sprintf('the site %d is none of the plan', $siteId->value),
            );
        }

        return $this->extensionsBySite[$siteId->value];
    }
}
