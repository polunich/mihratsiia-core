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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;

/**
 * whether a registration a check kept still stands:
 * whether the code that registered the extension on a site still does there,
 * as far as a process of another site can read.
 * a site was deleted, a plugin deactivated or removed since the check,
 * and the registration stays kept until the next one.
 * it stands on a site that keeps it and exists
 *
 * - while its owner is installed and, where the owner ran on the whole
 *   network, still does: a site that kept it so and runs the owner
 *   on its own since registers it another way, which its next check keeps;
 * - where the owner ran on the site, while that site still runs it;
 * - where no owner is known, or other code registered the extension
 *   in the name of an owner that does not run: nothing read here tells
 *   whether that code still does
 *
 * @internal
 */
final readonly class Standing
{
    public function __construct(
        private InstalledCode $installedCode,
        private Presences $presences,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * the lowest site the registration stands on, null where it stands on none
     *
     * @param iterable<list<SiteId>> $recordedSites the sites
     *                                              that keep the registration,
     *                                              lowest first, a part
     *                                              at a time: no part is asked
     *                                              for past the one
     *                                              that holds the answer
     *
     * @throws DatabaseException
     */
    public function siteOf(
        Registration $registration,
        iterable $recordedSites,
    ): ?SiteId {
        if (! $this->isRegisteredStill($registration)) {
            return null;
        }

        foreach ($recordedSites as $siteIds) {
            $sites = array_map(
                static fn(Site $site): SiteId => $site->id,
                array_values($this->siteDirectory->load($siteIds)),
            );
            $running = $this->running($registration, $sites);

            if ([] !== $running) {
                return $running[0];
            }
        }

        return null;
    }

    /**
     * what holds for every site that keeps the registration
     */
    private function isRegisteredStill(Registration $registration): bool
    {
        if (null === $registration->owner) {
            return true;
        }

        if (! $this->installedCode->isInstalled($registration->owner)) {
            return false;
        }

        return Activation::Network !== $registration->activation
            || $this->presences->isNetworkWide($registration->owner);
    }

    /**
     * @param list<SiteId> $siteIds sites of the network, lowest first
     *
     * @return list<SiteId> those on which the registration stands, lowest first
     *
     * @throws DatabaseException
     */
    private function running(Registration $registration, array $siteIds): array
    {
        if (
            null === $registration->owner
            || Activation::Site !== $registration->activation
        ) {
            return $siteIds;
        }

        return $this->presences->sitesRunning($registration->owner, $siteIds);
    }
}
