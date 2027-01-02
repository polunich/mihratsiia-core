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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Runs;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\RunFinished;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\RunStarted;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * the history as a run writes it,
 * in the process that executes it under the lock of its network:
 * the run as it begins, an outcome as each migration ends, and the finish;
 * an outcome of a change to the ledger is kept with that change,
 * both or neither (`keep()`).
 * the start and the finish of a run of any kind are published from here.
 * while it executes, a run also holds a lock of its own
 * (`RunId::lockPurpose()`), by which a reader tells a running run
 * from an abandoned one (`Run::seenWithLock()`).
 * the id follows the highest the runs and the ledger's rows hold,
 * so no id repeats once jobs are deleted, which keep the latest run.
 * runs of several networks begin at once and share the ids: an id is of the run
 * that holds its lock and finds it recorded by none, the others pass it over
 *
 * @internal
 */
final readonly class RunHistory
{
    public function __construct(
        private Runs $runs,
        private Outcomes $outcomes,
        private Entries $entries,
        private Lock $networkLock,
        private Sites $sites,
        private Networks $networks,
        private UnitOfWork $unitOfWork,
        private ClockInterface $clock,
        private EventBus $eventBus,
    ) {}

    /**
     * the run's row is saved running only once its own lock is taken,
     * so a reader never sees a live run abandoned. the report the work returns
     * finishes the run; a throw from it, or from a listener of the start,
     * leaves the row running (`RunState::Abandoned`)
     *
     * @template T of Report
     *
     * @param RunId|null $undoneRunId the migrate run a rollback undoes
     * @param Closure(Run): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LogicException when no session holds the lock of the network
     * @throws LockHeldException when the work throws it
     * @throws ListenerFailedException when a listener of the start
     *                                 or of the finish throws
     */
    public function execute(
        RunKind $kind,
        Origin $origin,
        JobId $jobId,
        ?RunId $undoneRunId,
        Closure $work,
    ): Report {
        if (null === $this->networkLock->holder()) {
            throw new LogicException(
                'a run begins under the lock of its network',
            );
        }

        $execute = fn(RunId $id): Report => $this->executeHolding(
            $id,
            $kind,
            $origin,
            $jobId,
            $undoneRunId,
            $work,
        );
        $id = null;

        do {
            $id     = $this->followingId($id);
            $report = $this->executeUnlessTaken($id, $execute);
        } while (null === $report);

        return $report;
    }

    /**
     * the migrate run that a rollback of the job undid in a process
     * of this site, as far as it came; null where none began
     *
     * @throws DatabaseException
     */
    public function undoneId(JobId $jobId): ?RunId
    {
        return $this->runs->undoneId($jobId, $this->sites->servedId());
    }

    /**
     * @throws DatabaseException
     */
    public function record(RunId $id, Outcome|RunOutcome $outcome): void
    {
        $this->outcomes->add(
            $outcome instanceof Outcome
                ? RunOutcome::of($id, $outcome)
                : $outcome,
        );
    }

    /**
     * a change of the ledger and the outcome that tells of it, kept both
     * or neither: the history never tells of a change the ledger lacks,
     * nor does the ledger hold one the history leaves out
     *
     * @param Closure(): void $change the write of the ledger,
     *                                which opens no unit of work of its own
     *
     * @param-immediately-invoked-callable $change
     *
     * @throws DatabaseException
     */
    public function keep(
        RunId $id,
        Outcome|RunOutcome $outcome,
        Closure $change,
    ): void {
        $this->keepAll($id, [$outcome], $change);
    }

    /**
     * a change of every target that recorded the migration,
     * kept with the outcome that tells how many targets it changed,
     * or not at all, as `keep()` keeps one
     *
     * @param Closure(): int $change the write of the ledger,
     *                               which opens no unit of work of its own
     *                               and answers how many targets it changed
     *
     * @param-immediately-invoked-callable $change
     *
     * @return int how many targets the change changed
     *
     * @throws DatabaseException
     */
    public function keepOverTargets(
        RunId $id,
        MigrationId $migrationId,
        Result $result,
        Closure $change,
    ): int {
        return $this->unitOfWork->run(
            fn(): int => $this->changeAndRecordTargets(
                $id,
                $migrationId,
                $result,
                $change,
            ),
        );
    }

    /**
     * a change of the ledger that several outcomes tell of,
     * as the rows of a target dropped at once, kept with all of them
     * or not at all, as `keep()` keeps one
     *
     * @param list<Outcome|RunOutcome> $outcomes
     * @param Closure(): void $change
     *
     * @param-immediately-invoked-callable $change
     *
     * @throws DatabaseException
     */
    public function keepAll(RunId $id, array $outcomes, Closure $change): void
    {
        $this->unitOfWork->run(
            fn() => $this->changeAndRecord($id, $outcomes, $change),
        );
    }

    /**
     * the id after the highest taken: by a run recorded, by a row
     * of the ledger, or by a run met before, which records its own in its time
     *
     * @throws DatabaseException
     */
    private function followingId(?RunId $met): RunId
    {
        return RunId::following(
            $met,
            $this->runs->highestId(),
            $this->entries->highestRunId(),
        );
    }

    /**
     * the run under the lock of its id
     *
     * @template T of Report
     *
     * @param Closure(RunId): T $execute
     *
     * @param-immediately-invoked-callable $execute
     *
     * @return T|null null where a run of another network took the id:
     *                it holds its lock, or it is recorded since the id was read
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException when the work throws it
     * @throws ListenerFailedException
     */
    private function executeUnlessTaken(RunId $id, Closure $execute): ?Report
    {
        $lock = $this->networkLock->forPurpose(
            Area::NAMESPACE_NAME,
            $id->lockPurpose(),
        );

        try {
            $held = $lock->take();
        } catch (LockHeldException) {
            return null;
        }

        return $held->run(
            fn(): ?Report => $this->executeUnlessRecorded($id, $execute),
        );
    }

    /**
     * @template T of Report
     *
     * @param Closure(RunId): T $execute
     *
     * @param-immediately-invoked-callable $execute
     *
     * @return T|null null where a run took the id, or a later one,
     *                since it was read
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LockHeldException
     * @throws ListenerFailedException
     */
    private function executeUnlessRecorded(RunId $id, Closure $execute): ?Report
    {
        return $this->followingId(null)->value > $id->value
            ? null
            : $execute($id);
    }

    /**
     * the run from its row saved running to its finish,
     * in the process that holds its lock
     *
     * @template T of Report
     *
     * @param Closure(Run): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws DatabaseException
     * @throws ListenerFailedException
     */
    private function executeHolding(
        RunId $id,
        RunKind $kind,
        Origin $origin,
        JobId $jobId,
        ?RunId $undoneRunId,
        Closure $work,
    ): Report {
        $run = Run::begun(
            $id,
            $this->networks->servedId(),
            $kind,
            $this->sites->servedId(),
            $origin,
            $jobId,
            $undoneRunId,
            $this->clock->now(),
        );

        $this->runs->save($run);
        $this->eventBus->publish(new RunStarted($id, $kind));

        $report = $work($run);

        $this->finish($run, $report);

        $this->eventBus->publish(
            new RunFinished($id, $kind, $report),
        );

        return $report;
    }

    /**
     * @param Closure(): int $change
     *
     * @param-immediately-invoked-callable $change
     *
     * @return int how many targets the change changed
     *
     * @throws DatabaseException
     */
    private function changeAndRecordTargets(
        RunId $id,
        MigrationId $migrationId,
        Result $result,
        Closure $change,
    ): int {
        $targetCount = $change();

        $this->outcomes->add(
            RunOutcome::overTargets($id, $migrationId, $result, $targetCount),
        );

        return $targetCount;
    }

    /**
     * @param list<Outcome|RunOutcome> $outcomes
     * @param Closure(): void $change
     *
     * @param-immediately-invoked-callable $change
     *
     * @throws DatabaseException
     */
    private function changeAndRecord(
        RunId $id,
        array $outcomes,
        Closure $change,
    ): void {
        $change();

        foreach ($outcomes as $outcome) {
            $this->record($id, $outcome);
        }
    }

    /**
     * @throws DatabaseException
     */
    private function finish(Run $run, Report $report): void
    {
        $this->runs->save(
            $run->finished(
                isComplete: $run->kind->hasTimeLimit()
                    ? $report->isComplete()
                    : null,
                counts: RunCounts::of($report),
                refusals: $report->refusals(),
                finishTime: $this->clock->now(),
            ),
        );
    }
}
