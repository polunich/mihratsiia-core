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

use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\ForgottenTarget;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Scan;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * makes the ledger agree with the files on disk
 * where they are invalid (`StatusEntry::isInvalid()`), running no migration:
 * an applied versioned file that changed gets its checksum realigned
 * on the installation, on the network and on every site of it,
 * an applied file that is gone is marked deleted and kept as history,
 * and a file that cannot be read is refused.
 * a repeatable file that changed makes no migration invalid:
 * the next migrate run applies it again,
 * and realigning it would record contents no target received.
 * a checksum cannot tell a reworded comment from a rewritten `up()`, so calling
 * this is the operator stating the edit changed nothing a target needs again.
 * a failed migration needs no repair: the next migrate run applies it again.
 * an extension whose id the ledger keeps
 * for other code is refused (`Ownership`).
 * it reads the extensions alone,
 * the targets being every one of the network that recorded a migration of them;
 * the site it is served on only chooses the process.
 * what other networks recorded is theirs to repair.
 * the rows of sites that no longer exist are forgotten first and,
 * in the main network, those of networks that no longer exist,
 * of every extension, where the repair covers their kind.
 * each change is kept with its outcomes, all or none (`RunHistory::keepAll()`).
 * it holds the lock of the installation,
 * whose rows it may change, beside that of the network (`InstallationLock`)
 *
 * @internal
 */
final readonly class Repair
{
    public function __construct(
        private Registry $registry,
        private Files $files,
        private Entries $entries,
        private InstallationLock $installationLock,
        private Sites $sites,
        private Networks $networks,
        private RunHistory $history,
        private Ownership $ownership,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions null
     *                                           for every registered extension
     * @param MigrationName|null $migrationName one migration, null
     *                                          for every one of the extensions
     * @param non-empty-list<TargetKind>|null $targetKinds the migrations
     *                                                     of these kinds alone,
     *                                                     null for every one
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the repair's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        ?array $extensions,
        ?MigrationName $migrationName,
        int $lockWaitSeconds,
        Origin $origin,
        JobId $jobId,
        ?array $targetKinds = null,
    ): RepairReport {
        return $this->installationLock->runExclusively(
            fn(): RepairReport => $this->repair(
                $extensions,
                $migrationName,
                $origin,
                $jobId,
                $targetKinds,
            ),
            $lockWaitSeconds,
        );
    }

    /**
     * a repair is a run of the history, recorded once the extensions are read,
     * so a registry that cannot be read records none; one of a ledger
     * that holds no row finds nothing to repair and records nothing
     *
     * @param list<ExtensionId>|null $extensions
     * @param non-empty-list<TargetKind>|null $targetKinds
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the repair's events throws
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException never: `RunHistory::execute()` declares it,
     *                           and the work takes no lock
     */
    private function repair(
        ?array $extensions,
        ?MigrationName $migrationName,
        Origin $origin,
        JobId $jobId,
        ?array $targetKinds,
    ): RepairReport {
        if ($this->entries->isEmpty()) {
            return new RepairReport([], [], [], []);
        }

        $scan = Scan::of($this->registry, $this->files, $extensions);
        $scan = $scan->refusing(
            $this->ownership->claim($scan->extensions()),
        );

        return $this->history->execute(
            RunKind::Repair,
            $origin,
            $jobId,
            null,
            fn(Run $run): RepairReport => $this->repairRun(
                $run,
                $scan,
                $migrationName,
                $targetKinds,
            ),
        );
    }

    /**
     * the repair as a run of the history: the rows of targets gone forgotten,
     * each invalid migration whose file is gone marked deleted,
     * each one whose file is readable realigned to it, the others refused
     *
     * @param non-empty-list<TargetKind>|null $targetKinds
     *
     * @throws DatabaseException
     */
    private function repairRun(
        Run $run,
        Scan $scan,
        ?MigrationName $migrationName,
        ?array $targetKinds,
    ): RepairReport {
        $targetKinds ??= TargetKind::cases();

        $forgotten = $this->forgetGoneTargets($run->id, $targetKinds);
        $realigned = [];
        $deleted   = [];
        $refusals  = array_values($scan->refusals);
        $invalid   = $this->invalidMigrations(
            $scan,
            $migrationName,
            $targetKinds,
        );

        foreach ($invalid as $status) {
            $migrationId = $status->id->migrationId;
            $label       = $migrationId->label();

            if (! $status->isOnDisk) {
                if (! isset($deleted[$label])) {
                    $this->markDeleted($run->id, $migrationId);

                    $deleted[$label] = $migrationId;
                }

                continue;
            }

            if (null !== $status->fileFailure) {
                $refusals[] = new Refusal($label, $status->fileFailure);

                continue;
            }

            $checksum = $status->fileChecksum;

            if (null !== $checksum && ! isset($realigned[$label])) {
                $this->realign($run->id, $migrationId, $checksum);

                $realigned[$label] = $migrationId;
            }
        }

        return new RepairReport(
            array_values($realigned),
            array_values($deleted),
            $forgotten,
            $refusals,
        );
    }

    /**
     * the migration marked deleted on every target of the network,
     * as its outcome tells
     *
     * @throws DatabaseException
     */
    private function markDeleted(RunId $runId, MigrationId $migrationId): void
    {
        $this->history->keep(
            $runId,
            new RunOutcome($runId, $migrationId, null, Result::Deleted),
            fn() => $this->entries->markDeleted($migrationId),
        );
    }

    /**
     * the migration's rows realigned to the checksum of its file,
     * as its outcome tells
     *
     * @throws DatabaseException
     */
    private function realign(
        RunId $runId,
        MigrationId $migrationId,
        Checksum $checksum,
    ): void {
        $this->history->keep(
            $runId,
            new RunOutcome($runId, $migrationId, null, Result::Realigned),
            fn() => $this->entries->realign($migrationId, $checksum),
        );
    }

    /**
     * the rows of each site and network that no longer exists dropped
     *
     * @param non-empty-list<TargetKind> $targetKinds
     *
     * @return list<ForgottenTarget>
     *
     * @throws DatabaseException
     */
    private function forgetGoneTargets(RunId $runId, array $targetKinds): array
    {
        $forgotten = [];

        foreach ($this->entries->targets() as $target) {
            if (
                in_array($target->kind(), $targetKinds, true)
                && $this->isGone($target)
            ) {
                $forgotten[] = $this->forgetTarget($runId, $target);
            }
        }

        return $forgotten;
    }

    /**
     * the rows of the target dropped,
     * as an outcome of each of its migrations tells
     *
     * @throws DatabaseException
     */
    private function forgetTarget(RunId $runId, Target $target): ForgottenTarget
    {
        $outcomes = array_map(
            static fn(MigrationId $migrationId): RunOutcome => new RunOutcome(
                $runId,
                $migrationId,
                $target,
                Result::Forgotten,
            ),
            $this->entries->migrationIdsAt($target),
        );

        $this->history->keepAll(
            $runId,
            $outcomes,
            fn() => $this->entries->removeTarget($target),
        );

        return new ForgottenTarget($target, count($outcomes));
    }

    /**
     * @throws DatabaseException
     */
    private function isGone(Target $target): bool
    {
        if ($target->isSite()) {
            return ! $this->sites->exists($target->siteId);
        }

        return ! array_any(
            $this->networks->ids(),
            static fn(NetworkId $networkId): bool
                => $target->networkId?->equals($networkId) ?? true,
        );
    }

    /**
     * where each selected migration of the readable extensions is invalid,
     * read from the rows that froze a checksum, one row of each checksum
     * (`Entries::frozenEntries()`). one that another network alone froze
     * is left out: nothing this repair changes holds it
     *
     * @param non-empty-list<TargetKind> $targetKinds
     *
     * @return list<StatusEntry> in the order of the extensions,
     *                           then of their rows
     *
     * @throws DatabaseException
     */
    private function invalidMigrations(
        Scan $scan,
        ?MigrationName $migrationName,
        array $targetKinds,
    ): array {
        $invalid = [];

        foreach ($scan->availableMigrations as $migrations) {
            foreach ($this->entries->frozenEntries(
                [$migrations->extension->id],
            ) as $row) {
                $name   = $row->id->migrationId->migrationName;
                $file   = $migrations->file($name);
                $status = StatusEntry::of($row->id, $file, $row);

                if (
                    (null !== $migrationName && ! $migrationName->equals($name))
                    || ! $status->isInvalid()
                ) {
                    continue;
                }

                $alike = $this->entries->frozenAlike($row);

                if (null === $alike) {
                    continue;
                }

                // a migration is of the kind whose directory holds its file,
                // and one whose file is gone of the kind that recorded it
                $kind = $file->targetKind ?? $alike->id->target->kind();

                if (in_array($kind, $targetKinds, true)) {
                    $invalid[] = $status;
                }
            }
        }

        return $invalid;
    }
}
