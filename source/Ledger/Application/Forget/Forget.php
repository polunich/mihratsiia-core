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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Forget;

use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Scope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;

/**
 * forgets what the ledger keeps of an extension id no code keeps:
 * the rows of each of its migrations on the network and on its sites,
 * each with its outcome in the history, and its skips.
 * its rows of the installation and its owner,
 * which the networks share, go with the rows of the last network that has any,
 * or where the plugin that keeps the id leaves the installation,
 * which takes the rows of every network.
 * the migrations run again wherever code registers the id later,
 * as for an id never seen.
 * it holds the lock of the installation beside that of the network,
 * so that of two networks that forget an id at once
 * the second finds itself the last, and the locks of every network
 * where it takes the rows of them all (`InstallationLock`)
 *
 * @internal
 */
final readonly class Forget
{
    public function __construct(
        private Registry $registry,
        private InstallationLock $installationLock,
        private RunHistory $history,
        private Entries $entries,
        private Skips $skips,
        private Ownership $ownership,
    ) {}

    /**
     * @param Owner|null $leavingOwner the plugin that leaves as the rows
     *                                 are forgotten, as it uninstalls itself;
     *                                 null where none leaves
     *
     * @throws InvalidExtensionException when the code
     *                                   registers an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the forget's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        ExtensionId $extensionId,
        ?Owner $leavingOwner,
        int $lockWaitSeconds,
        Origin $origin,
        JobId $jobId,
    ): ForgetReport {
        $forget = fn(): ForgetReport
            => $this->forget($extensionId, $leavingOwner, $origin, $jobId);

        if (null === $leavingOwner) {
            return $this->installationLock->runExclusively(
                $forget,
                $lockWaitSeconds,
            );
        }

        return $this->installationLock->runHoldingEveryNetwork(
            $forget,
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
     *                                 of the forget's events throws
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException never: `RunHistory::execute()` declares it,
     *                           and the work takes no lock
     */
    private function forget(
        ExtensionId $extensionId,
        ?Owner $leavingOwner,
        Origin $origin,
        JobId $jobId,
    ): ForgetReport {
        $registrant = $this->registry->find($extensionId);

        return $this->history->execute(
            RunKind::Forget,
            $origin,
            $jobId,
            null,
            fn(Run $run): ForgetReport => $this->forgetUnlessRefused(
                $run,
                $extensionId,
                $registrant,
                $leavingOwner,
            ),
        );
    }

    /**
     * @param Extension|null $registrant the extension the code
     *                                   of the process registers under the id,
     *                                   null where none does
     *
     * @throws DatabaseException
     */
    private function forgetUnlessRefused(
        Run $run,
        ExtensionId $extensionId,
        ?Extension $registrant,
        ?Owner $leavingOwner,
    ): ForgetReport {
        $refusal = $this->ownership->refusalToForget(
            $extensionId,
            $registrant,
            $leavingOwner,
        );

        if (null !== $refusal) {
            return ForgetReport::refused($extensionId, $refusal);
        }

        $isLast = null !== $leavingOwner
            || ! $this->entries->hasAnyOf($extensionId, Scope::OtherNetworks);

        if ($isLast) {
            return $this->forgetWhole($run, $extensionId);
        }

        return new ForgetReport(
            $extensionId,
            $this->forgetRows($run, $extensionId, [Scope::Network]),
            null,
            [],
        );
    }

    /**
     * the owner goes last, so the id stays refused to other code
     * until no row of it is left
     *
     * @throws DatabaseException
     */
    private function forgetWhole(Run $run, ExtensionId $extensionId): ForgetReport
    {
        $forgotten = $this->forgetRows($run, $extensionId, Scope::cases());

        return new ForgetReport(
            $extensionId,
            $forgotten,
            $this->ownership->forget($extensionId),
            [],
        );
    }

    /**
     * the rows of each migration go with the outcome that tells of them,
     * so a forget cut short leaves the history and the ledger agreeing;
     * the skips, of which the history of this run tells nothing, go before
     *
     * @param non-empty-list<Scope> $scopes
     *
     * @return list<MigrationId> the migrations whose rows it dropped
     *
     * @throws DatabaseException
     */
    private function forgetRows(
        Run $run,
        ExtensionId $extensionId,
        array $scopes,
    ): array {
        $this->skips->removeExtension($extensionId, $scopes);

        $forgotten = $this->entries->migrationIdsOf($extensionId, $scopes);

        foreach ($forgotten as $migrationId) {
            $this->history->keepOverTargets(
                $run->id,
                $migrationId,
                Result::Forgotten,
                fn(): int
                    => $this->entries->removeMigration($migrationId, $scopes),
            );
        }

        return $forgotten;
    }
}
