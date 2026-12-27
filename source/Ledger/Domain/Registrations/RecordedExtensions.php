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

use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the extensions the code of a site registers, read from what a check
 * kept of them (`Registration`) and taken as a migrate run of that site
 * would take them (`RefusedExtensions`), by any process
 *
 * @internal
 */
final readonly class RecordedExtensions
{
    public function __construct(
        private InstalledCode $installedCode,
        private RefusedExtensions $refusedExtensions,
    ) {}

    /**
     * @param list<Registration> $registrations those of one site, or a part
     *                                          of them that holds, with each,
     *                                          those it runs after
     * @param SiteId $registeringSite the site whose code registers them
     *
     * @throws InvalidExtensionException when the extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     */
    public function among(
        array $registrations,
        SiteId $registeringSite,
    ): SelectedExtensions {
        $extensions = [];
        $baselines  = [];

        foreach ($registrations as $registration) {
            $extensions[] = $registration->extension($this->installedCode);

            if (null !== $registration->baseline) {
                $baselines[$registration->extensionId->value]
                    = $registration->baseline;
            }
        }

        return $this->refusedExtensions->amongRecorded(
            $extensions,
            $baselines,
            $registeringSite,
        );
    }
}
