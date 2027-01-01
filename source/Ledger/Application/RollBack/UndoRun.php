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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack;

use Closure;
use Generator;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\CheckRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadUndoneEntries;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\UndoneRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\Dependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Attempt;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationFailed;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationPaused;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationRolledBack;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationStarted;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallAtTarget;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\TakeSteps;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\CursorTooLongException;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * undoes a migrate run: `down()` of every versioned migration it applied,
 * or its steps (`BatchedReversible`),
 * in the reverse of the order its outcomes tell. each row is marked rolling
 * back before its `down()`, and rolled back after it, in one unit of work
 * with its outcome, so the next migrate run applies the migration again.
 * mysql commits implicitly around DDL,
 * so `down()` and the row that tells of it are never one unit:
 * a rollback cut off between them leaves the row rolling back,
 * and the next rollback of the run runs `down()` again (`Reversible`),
 * or goes on at the cursor its steps left.
 * a `down()` that throws stops the rollback and leaves its row failed,
 * from which the next rollback of the run goes on alike,
 * while a migrate run applies the migration again on top of what is left.
 * the repeatable migrations it applied stay applied:
 * a repeatable migration holds no earlier contents to go back to.
 *
 * everything is checked before anything is undone,
 * and one problem refuses the whole rollback (`CheckRollback`).
 * past the time limit it undoes no further migration, and takes no further step
 * of the one it is at: it is not complete, and the next rollback of the run
 * goes on with what is left, everything checked again.
 * one that undoes a migration of the installation holds the lock
 * of the installation (`InstallationLock`) beside that of the network.
 * a run of another network is as one the history does not hold.
 * a failure of the tables, or a listener of its events that throws,
 * ends the rollback where it stands,
 * its run left running and the rows it did not reach as they were
 *
 * @internal
 */
final readonly class UndoRun
{
    /**
     * a migration whose `down()` threw: `detail`, what it threw
     */
    public const string FAILED = Area::NAMESPACE_NAME . '/rollback failed';

    public function __construct(
        private ReadUndoneEntries $readUndoneEntries,
        private CheckRollback $checkRollback,
        private Entries $entries,
        private Dependencies $dependencies,
        private Lock $networkLock,
        private InstallationLock $installationLock,
        private Networks $networks,
        private CallAtTarget $callAtTarget,
        private TakeSteps $takeSteps,
        private RunHistory $history,
        private ClockInterface $clock,
        private MonotonicClock $monotonicClock,
        private EventBus $eventBus,
        private Ownership $ownership,
    ) {}

    /**
     * @param Closure(): ?UndoneRun $find tells the migrate run to undo,
     *                                    null where there is none,
     *                                    as it stands under the lock
     *                                    of the network
     * @param JobId $jobId the job the rollback is a step of
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the rollback's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        Closure $find,
        Limits $limits,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        $wait = LockWait::start(
            $this->monotonicClock,
            $limits->lockWaitSeconds,
        );

        return $this->networkLock->take($wait->remainingSeconds())->run(
            fn(): RollBackReport
                => $this->rollBack($find, $limits, $wait, $origin, $jobId),
        );
    }

    /**
     * a rollback that finds a migrate run to undo is a run of the history,
     * its refusals included; one that finds none changes nothing
     * and records nothing, as one over a ledger that holds no row.
     * it is recorded once the registry is read,
     * so a registry that cannot be read records none
     *
     * @param Closure(): ?UndoneRun $find
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the rollback's events throws
     * @throws LockHeldException when another network holds the lock
     *                           of the installation past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function rollBack(
        Closure $find,
        Limits $limits,
        LockWait $wait,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        $deadline = Deadline::after(
            $this->monotonicClock,
            $limits->timeLimitSeconds,
        );
        $run = $find();

        if (null === $run) {
            return new RollBackReport(null);
        }

        $execute = fn(): RollBackReport
            => $this->execute($run, $deadline, $origin, $jobId);

        if (! $this->mayUndoInstallation($run)) {
            return $execute();
        }

        return $this->installationLock->runExclusively(
            $execute,
            $wait->remainingSeconds(),
        );
    }

    /**
     * @throws ListenerFailedException when a listener
     *                                 of the rollback's events throws
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException never: `RunHistory::execute()` declares it,
     *                           and the work takes no lock
     */
    private function execute(
        UndoneRun $undoneRun,
        Deadline $deadline,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        return $this->history->execute(
            RunKind::RollBack,
            $origin,
            $jobId,
            $undoneRun->id,
            fn(Run $run): RollBackReport
                => $this->undoRun($run, $undoneRun, $deadline),
        );
    }

    /**
     * whether the rollback may undo a migration of the installation:
     * where several networks share it, it is refused
     *
     * @throws DatabaseException
     */
    private function mayUndoInstallation(UndoneRun $run): bool
    {
        return 1 === count($this->networks->ids())
            && array_any(
                ($this->readUndoneEntries)($run->id, $run->selection),
                static fn(Entry $entry): bool
                    => TargetKind::Installation === $entry->id->target->kind(),
            );
    }

    /**
     * the rollback as a run of the history: refused whole where a migration
     * is refused, otherwise each undone, the last applied first,
     * until one fails or the time is over
     *
     * @throws ListenerFailedException when a listener
     *                                 of the rollback's events throws
     * @throws DatabaseException
     */
    private function undoRun(
        Run $run,
        UndoneRun $undoneRun,
        Deadline $deadline,
    ): RollBackReport {
        $checked = ($this->checkRollback)(
            $undoneRun,
            $this->ownership->claim(...),
        );

        if ([] !== $checked->plan->refusals) {
            return new RollBackReport(
                $undoneRun->id,
                refusals: $checked->plan->refusals,
            );
        }

        $outcomes   = [];
        $isComplete = true;

        foreach ($checked->undoable as [$entry, $migration]) {
            if ($deadline->hasPassed()) {
                $isComplete = false;

                break;
            }

            $outcome    = $this->undo($entry, $migration, $run->id, $deadline);
            $outcomes[] = $outcome;

            if (Result::RolledBack !== $outcome->result) {
                $isComplete = Result::Failed === $outcome->result;

                break;
            }
        }

        return new RollBackReport(
            $undoneRun->id,
            $outcomes,
            isComplete: $isComplete,
        );
    }

    /**
     * a failure of the tables or of a listener is thrown on,
     * never recorded as what the migration came to
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of the rollback's events throws
     */
    private function undo(
        Entry $entry,
        Reversible|BatchedReversible $migration,
        RunId $runId,
        Deadline $deadline,
    ): Outcome {
        $entry = $entry->rollingBack();

        $this->entries->save($entry);
        $this->eventBus->publish(new MigrationStarted(
            $entry->id->migrationId,
            $entry->id->target,
            Direction::Down,
        ));

        $context = new Context(
            $entry->id->migrationId,
            $entry->id->target,
            Direction::Down,
            $this->eventBus,
        );
        $attempt   = new Attempt($runId, $this->clock->now());
        $stopwatch = Stopwatch::start($this->monotonicClock);

        try {
            $entries = $this->callDown(
                $migration,
                $context,
                $entry,
                $deadline,
            );

            // the row of each step is kept as the step ends,
            // so a failure after it keeps what the steps undid
            foreach ($entries as $entry) {
                $this->entries->save($entry);
            }

            if (! $entries->getReturn()) {
                $outcome = Outcome::fromContext(
                    $context,
                    Result::Paused,
                    $stopwatch->elapsedMilliseconds(),
                );

                $this->history->record($runId, $outcome);
                $this->eventBus->publish(
                    new MigrationPaused($outcome, Direction::Down),
                );

                return $outcome;
            }

            $outcome = Outcome::fromContext(
                $context,
                Result::RolledBack,
                $stopwatch->elapsedMilliseconds(),
            );
            $rolledBack = $entry->rolledBack(
                $attempt,
                $this->clock->now(),
                $outcome->durationMilliseconds,
            );

            $this->history->keep(
                $runId,
                $outcome,
                fn() => $this->saveRolledBack($rolledBack),
            );
            $this->eventBus->publish(new MigrationRolledBack($outcome));

            return $outcome;
        } catch (DatabaseException|ListenerFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $error = new Reason(
                self::FAILED,
                ['detail' => ErrorDescription::of($exception)],
            );
            $outcome = Outcome::failed(
                $context,
                $stopwatch->elapsedMilliseconds(),
                $error,
            );

            $failed = $entry->failed(
                $attempt,
                $this->clock->now(),
                $outcome->durationMilliseconds,
                $error,
            );

            $this->history->keep(
                $runId,
                $outcome,
                fn() => $this->entries->save($failed),
            );
            $this->eventBus->publish(
                new MigrationFailed($outcome, Direction::Down, $exception),
            );

            return $outcome;
        }
    }

    /**
     * runs `down()`, or the steps of one undone in steps from the cursor
     * of its row
     *
     * @param Entry $entry the row, rolling back
     *
     * @return Generator<int, Entry, mixed, bool> the row with the cursor
     *                                            of each step as it ends;
     *                                            then false where the deadline
     *                                            passed after a step
     *                                            that was not the last
     *
     * @throws CursorTooLongException where a step leaves a cursor
     *                                the ledger does not keep
     * @throws QueryFailedException where a query of the migration failed
     */
    private function callDown(
        Reversible|BatchedReversible $migration,
        Context $context,
        Entry $entry,
        Deadline $deadline,
    ): Generator {
        if ($migration instanceof Reversible) {
            ($this->callAtTarget)(
                $context->target,
                static fn() => $migration->down($context),
            );

            return true;
        }

        $steps = ($this->takeSteps)(
            $context->target,
            static fn(?string $cursor): ?string
                => $migration->stepDown($context, $cursor),
            $entry->progress,
            $deadline,
        );

        foreach ($steps as $cursor) {
            yield $entry->progressed($cursor);
        }

        return $steps->getReturn();
    }

    /**
     * a migration undone needs no other one, so what is recorded of its needs
     * goes too: left there, it would be outstanding for the next migrate run
     * to drop
     *
     * @throws DatabaseException
     */
    private function saveRolledBack(Entry $rolledBack): void
    {
        $this->entries->save($rolledBack);
        $this->dependencies->removeOf($rolledBack->id);
    }
}
