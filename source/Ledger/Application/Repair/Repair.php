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
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairedMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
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
        private Skips $skips,
        private InstallationLock $installationLock,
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
            $this->ownership->claim($scan->available->extensions()),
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
                $deleted[$label] ??= $this->markDeleted(
                    $run->id,
                    $migrationId,
                );

                continue;
            }

            if (null !== $status->fileFailure) {
                $refusals[] = Refusal::ofMigration(
                    $migrationId,
                    $status->fileFailure,
                );

                continue;
            }

            $checksum = $status->fileChecksum;

            if (null !== $checksum) {
                $realigned[$label] ??= $this->realign(
                    $run->id,
                    $migrationId,
                    $checksum,
                );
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
    private function markDeleted(
        RunId $runId,
        MigrationId $migrationId,
    ): RepairedMigration {
        $targetCount = $this->history->keepOverTargets(
            $runId,
            $migrationId,
            Result::Deleted,
            fn(): int => $this->entries->markDeleted($migrationId),
        );

        return new RepairedMigration($migrationId, $targetCount);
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
    ): RepairedMigration {
        $targetCount = $this->history->keepOverTargets(
            $runId,
            $migrationId,
            Result::Realigned,
            fn(): int => $this->entries->realign($migrationId, $checksum),
        );

        return new RepairedMigration($migrationId, $targetCount);
    }

    /**
     * the rows of each site and network that no longer exists dropped,
     * and its skips, of which no outcome tells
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

        $ofEntries = self::ofKinds($targetKinds, $this->entries->goneTargets());

        foreach ($ofEntries as $target) {
            $forgotten[] = $this->forgetTarget($runId, $target);
        }

        $ofSkips = self::ofKinds($targetKinds, $this->skips->goneTargets());

        foreach ($ofSkips as $target) {
            $this->skips->removeTarget($target);
        }

        return $forgotten;
    }

    /**
     * @param non-empty-list<TargetKind> $targetKinds
     * @param list<Target> $targets
     *
     * @return list<Target>
     */
    private static function ofKinds(array $targetKinds, array $targets): array
    {
        return array_values(array_filter(
            $targets,
            static fn(Target $target): bool
                => in_array($target->kind(), $targetKinds, true),
        ));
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
        $rows    = [];

        foreach (
            $this->entries->frozenEntries($scan->available->ids()) as $row
        ) {
            $rows[$row->id->migrationId->extensionId->value][] = $row;
        }

        foreach ($scan->available as $id => $migrations) {
            foreach ($rows[$id] ?? [] as $row) {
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
