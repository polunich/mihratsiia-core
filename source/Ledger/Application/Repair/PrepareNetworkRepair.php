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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Repair;

use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\RequireExtensionSites;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairNetworkParameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;

/**
 * chooses the sites a repair of the installation and the network alone
 * goes over and the extensions it takes on each, from where the migrations
 * above the sites stand as it is asked (`NetworkStatus::repairPlan()`)
 *
 * @internal
 */
final readonly class PrepareNetworkRepair
{
    /**
     * each extension named has to be registered
     * on one site of the network at least
     */
    public const SiteRequirement REQUIREMENT = SiteRequirement::Registers;

    public function __construct(
        private RequireExtensionSites $requireExtensionSites,
        private ReadNetworkStatus $readNetworkStatus,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions null for every extension
     *                                           a site registers
     * @param MigrationName|null $migrationName one migration, null
     *                                          for every one of the extensions
     *
     * @throws InvalidExtensionException when no site of the network is known
     *                                   to register an extension;
     *                                   when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(
        ?array $extensions,
        ?MigrationName $migrationName,
        Limits $limits,
    ): RepairNetworkParameters {
        ($this->requireExtensionSites)(
            $extensions,
            null,
            self::REQUIREMENT,
        );

        return new RepairNetworkParameters(
            ($this->readNetworkStatus)($extensions)->repairPlan($migrationName),
            $extensions,
            $migrationName,
            $limits,
        );
    }
}
