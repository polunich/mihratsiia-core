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

namespace Polunich\Mihratsiia\Core\Ledger\Application\HandOver;

use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;

/**
 * hands an extension id over to the code that registers it
 * in this process (`Ownership::handOver()`), as a run of the history.
 * the networks share the owner, so it holds the lock of the installation
 * beside that of the network (`InstallationLock`),
 * of which a process that waits reads the holder from the run.
 * an id that no code of this process registers is refused,
 * its rows and its owner left as they are
 *
 * @internal
 */
final readonly class HandOver
{
    public function __construct(
        private Registry $registry,
        private InstallationLock $installationLock,
        private RunHistory $history,
        private Ownership $ownership,
    ) {}

    /**
     * @throws InvalidExtensionException when the code
     *                                   registers an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the hand-over's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        ExtensionId $extensionId,
        int $lockWaitSeconds,
        Origin $origin,
        JobId $jobId,
    ): HandOverReport {
        return $this->installationLock->runExclusively(
            fn(): HandOverReport
                => $this->handOver($extensionId, $origin, $jobId),
            $lockWaitSeconds,
        );
    }

    /**
     * the run is recorded once the registry is read,
     * so a registry that cannot be read records none
     *
     * @throws InvalidExtensionException when the code
     *                                   registers an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the hand-over's events throws
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException never: `RunHistory::execute()` declares it,
     *                           and the work takes no lock
     */
    private function handOver(
        ExtensionId $extensionId,
        Origin $origin,
        JobId $jobId,
    ): HandOverReport {
        $extension = $this->registry->find($extensionId);

        return $this->history->execute(
            RunKind::HandOver,
            $origin,
            $jobId,
            null,
            fn(): HandOverReport
                => $this->handOverExtension($extension, $extensionId),
        );
    }

    /**
     * hands the extension over, or refuses where none of the id is registered
     *
     * @throws DatabaseException
     */
    private function handOverExtension(
        ?Extension $extension,
        ExtensionId $extensionId,
    ): HandOverReport {
        if (null === $extension) {
            return self::notRegistered($extensionId);
        }

        return $this->ownership->handOver($extension);
    }

    /**
     * the hand-over refused, as no extension of the id is registered
     */
    private static function notRegistered(ExtensionId $extensionId): HandOverReport
    {
        return HandOverReport::refused(
            $extensionId,
            Refusal::ofExtension(
                $extensionId,
                InvalidExtensionException::notRegistered($extensionId)->reason,
            ),
        );
    }
}
