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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job;

use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\ChangesInstallation;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\TakenExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * prepares the migrate run by which this process's own site applies
 * what its extensions ask for (`Extension::withAutomaticMigration()`),
 * with no operator asking for it. it writes nothing,
 * and prepares none that would apply nothing
 * or stop at the lock of the installation, so no empty job is kept.
 * call it under the lock of the network
 *
 * @internal
 */
final readonly class PrepareAutomaticRun
{
    public function __construct(
        private Registry $registry,
        private RefusedExtensions $refusedExtensions,
        private ReadStatus $readStatus,
        private ChangesInstallation $changesInstallation,
        private InstallationLock $installationLock,
        private Sites $sites,
    ) {}

    /**
     * @param Origin $origin that of the run
     * @param bool $leavesBatched whether an extension stops
     *                            before its first batched migration
     *                            (`RunScope`)
     *
     * @return MigrateParameters|null null where it would apply nothing
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LockHeldException when it would change the installation
     *                           while another network holds the lock of it
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        Origin $origin,
        Limits $limits,
        bool $leavesBatched,
    ): ?MigrateParameters {
        $siteId     = $this->sites->servedId();
        $parameters = new MigrateParameters(
            SiteFields::withId($siteId),
            array_map(
                static fn(Extension $extension): ExtensionId => $extension->id,
                TakenExtensions::of($this->registry->extensions()),
            ),
            $limits,
            callsSitesAgain: false,
            leavesBatched: $leavesBatched,
        );
        $scope      = $parameters->scope($origin);
        $selection  = $parameters->selection($siteId);
        $extensions = $this->refusedExtensions->among($selection->extensions);
        $status     = $this->readStatus->among($selection, $extensions, $scope);

        if ([] === $status->plannedEntries()) {
            return null;
        }

        // asked about first: the lock is free almost always,
        // which spares reading the rows of the installation
        if (
            $this->installationLock->isHeld()
            && ($this->changesInstallation)($extensions, $scope)
        ) {
            throw LockHeldException::byAnotherNetwork(0);
        }

        return $parameters;
    }
}
