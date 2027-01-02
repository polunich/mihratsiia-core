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

namespace Polunich\Mihratsiia\Core\App\Application;

use Closure;
use Polunich\Mihratsiia\Core\App\Domain\UninstallReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\AutomaticExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * drops every table of the core, with what the ledger keeps of each extension,
 * and removes the options of the core on the sites,
 * unless the code of an extension would find the ledger empty
 * and apply its migrations again over what they made:
 * the plugin, must-use plugin or theme of the extension
 * is installed and stays, or it migrates automatically
 * and is not deleted with the drop.
 * the check and the drop hold the locks of every network
 * and of the installation (`InstallationLock`), so no run writes between them
 *
 * @internal
 */
final readonly class UninstallTables
{
    /**
     * @param Closure(): void $removeData removes every table of the core
     *                                    and its options on the sites,
     *                                    with no check
     */
    public function __construct(
        private InstallationLock $installationLock,
        private Ownership $ownership,
        private AutomaticExtensions $automaticExtensions,
        private Closure $removeData,
    ) {}

    /**
     * @param list<Owner> $deletedOwners the plugins, must-use plugins
     *                                   and themes whose files go
     *                                   with the drop, in the same process,
     *                                   whose extensions refuse nothing
     * @param list<Owner> $leavingOwners those deleted at some time after it,
     *                                   whose extensions refuse the drop
     *                                   where they migrate automatically
     * @param int $lockWaitSeconds how long to wait
     *                             for another process to let go of the lock
     *
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        array $deletedOwners,
        array $leavingOwners,
        int $lockWaitSeconds,
    ): UninstallReport {
        return $this->installationLock->runHoldingEveryNetwork(
            fn(): UninstallReport => $this->dropHolding(
                $deletedOwners,
                $leavingOwners,
            ),
            $lockWaitSeconds,
        );
    }

    /**
     * @param list<Owner> $deletedOwners
     * @param list<Owner> $leavingOwners
     *
     * @throws DatabaseException
     */
    private function dropHolding(
        array $deletedOwners,
        array $leavingOwners,
    ): UninstallReport {
        $refusals = [
            ...$this->ownership->refusalsToDrop(
                [...$deletedOwners, ...$leavingOwners],
            ),
            ...$this->automaticExtensions->refusalsToDrop(
                $this->ownership->installedExtensionIds($leavingOwners),
            ),
        ];
        $gone = $this->ownership->goneExtensionIds();

        if ([] === $refusals) {
            ($this->removeData)();
        }

        return new UninstallReport(
            isAllowed: true,
            refusals: $refusals,
            goneExtensionIds: $gone,
        );
    }
}
