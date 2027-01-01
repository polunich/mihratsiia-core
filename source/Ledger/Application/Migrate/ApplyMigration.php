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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Closure;
use Generator;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\FindEarlyDependents;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\AskCondition;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Attempt;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationApplied;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationFailed;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationPaused;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationSkipped;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationStarted;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallAtTarget;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\TakeSteps;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\CursorTooLongException;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\Event;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * applies one migration on one target of a migrate run, or skips it:
 * asks its condition, records the attempt, calls it,
 * and keeps what it came to with its row or its skip (`RunHistory`)
 *
 * @internal
 */
final readonly class ApplyMigration
{
    public function __construct(
        private Entries $entries,
        private Skips $skips,
        private Resolver $resolver,
        private CallAtTarget $callAtTarget,
        private TakeSteps $takeSteps,
        private AskCondition $askCondition,
        private FindEarlyDependents $findEarlyDependents,
        private RunHistory $history,
        private ClockInterface $clock,
        private MonotonicClock $monotonicClock,
        private EventBus $eventBus,
    ) {}

    /**
     * a failure of the tables ends the migrate run:
     * nothing after it could be recorded truthfully. a listener that throws,
     * one of a logged line included, ends it too, after what its event
     * announced was written; it is never recorded as the migration's failure
     *
     * @param Extension $extension of the migration
     * @param Entry|null $row the migration's row on the target
     *                        before this attempt, null for none
     * @param Deadline $deadline past which a batched migration
     *                           is paused after its step
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the migrate
     *                                 run's events throws
     */
    public function __invoke(
        Extension $extension,
        MigrationFile $file,
        Target $target,
        ?Entry $row,
        RunId $runId,
        Deadline $deadline,
    ): Outcome {
        $id      = new EntryId($file->id(), $target);
        $context = new Context(
            $id->migrationId,
            $target,
            Direction::Up,
            $this->eventBus,
        );
        $attempt   = new Attempt($runId, $this->clock->now());
        $stopwatch = Stopwatch::start($this->monotonicClock);

        try {
            $migration = $this->resolver->resolve($file);

            if (! ($this->askCondition)($migration, $context, $row)) {
                return $this->skip($id, $runId, $context, $stopwatch);
            }

            $this->tellEarlyDependents($extension, $id, $row, $context);

            // dropped before the row tells of the attempt:
            // a run that dies between the two leaves the migration
            // outstanding, which it is
            $this->skips->remove($id);

            $row = self::begun($file, $target, $row, $attempt);

            $this->entries->save($row);

            $this->eventBus->publish(
                new MigrationStarted($file->id(), $target, Direction::Up),
            );

            $rows = $this->callUp($migration, $context, $row, $deadline);

            // the row of each step is kept as the step ends,
            // so a failure after it keeps what the steps did
            foreach ($rows as $row) {
                $this->entries->save($row);
            }

            return $rows->getReturn()
                ? $this->complete($row, $runId, $context, $stopwatch)
                : $this->pause($row, $runId, $context, $stopwatch);
        } catch (DatabaseException|ListenerFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $error   = ErrorDescription::reason($exception);
            $outcome = Outcome::failed(
                $context,
                $stopwatch->elapsedMilliseconds(),
                $error,
            );
            $failed = $this->failed(
                $file,
                $target,
                $row,
                $attempt,
                $outcome,
                $error,
            );

            return $this->end(
                $runId,
                $outcome,
                fn() => $this->saveFailed($failed),
                new MigrationFailed($outcome, Direction::Up, $exception),
            );
        }
    }

    /**
     * runs `up()`, or the steps of a batched one from the cursor of its row
     *
     * @param Entry $row the row, begun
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
    private function callUp(
        Migration|Batched $migration,
        Context $context,
        Entry $row,
        Deadline $deadline,
    ): Generator {
        if (! $migration instanceof Batched) {
            ($this->callAtTarget)(
                $context->target,
                static fn() => $migration->up($context),
            );

            return true;
        }

        $steps = ($this->takeSteps)(
            $context->target,
            static fn(?string $cursor): ?string
                => $migration->step($context, $cursor),
            $row->progress,
            $deadline,
        );

        foreach ($steps as $cursor) {
            yield $row->progressed($cursor);
        }

        return $steps->getReturn();
    }

    /**
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the event throws
     */
    private function skip(
        EntryId $id,
        RunId $runId,
        Context $context,
        Stopwatch $stopwatch,
    ): Outcome {
        $outcome = Outcome::fromContext(
            $context,
            Result::Skipped,
            $stopwatch->elapsedMilliseconds(),
        );

        return $this->end(
            $runId,
            $outcome,
            fn() => $this->skips->add($id),
            new MigrationSkipped($outcome),
        );
    }

    /**
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the event throws
     */
    private function pause(
        Entry $row,
        RunId $runId,
        Context $context,
        Stopwatch $stopwatch,
    ): Outcome {
        $outcome = Outcome::fromContext(
            $context,
            Result::Paused,
            $stopwatch->elapsedMilliseconds(),
        );
        $paused = $row->paused(
            $this->clock->now(),
            $outcome->durationMilliseconds,
        );

        return $this->end(
            $runId,
            $outcome,
            fn() => $this->entries->save($paused),
            new MigrationPaused($outcome, Direction::Up),
        );
    }

    /**
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the event throws
     */
    private function complete(
        Entry $row,
        RunId $runId,
        Context $context,
        Stopwatch $stopwatch,
    ): Outcome {
        $outcome = Outcome::fromContext(
            $context,
            Result::Applied,
            $stopwatch->elapsedMilliseconds(),
        );
        $applied = $row->applied(
            $this->clock->now(),
            $outcome->durationMilliseconds,
        );

        return $this->end(
            $runId,
            $outcome,
            fn() => $this->entries->save($applied),
            new MigrationApplied($outcome),
        );
    }

    /**
     * logs with the migration each one that did not wait for it,
     * once however many runs its steps take
     *
     * @param Entry|null $row the row before this attempt, null for none
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the line throws
     */
    private function tellEarlyDependents(
        Extension $extension,
        EntryId $id,
        ?Entry $row,
        Context $context,
    ): void {
        if (null !== $row?->applyingCursor()) {
            return;
        }

        $early = ($this->findEarlyDependents)($extension, $id, $row);

        foreach ($early as $dependent) {
            $context->log(sprintf(
                '%s was to wait for this migration, and is applied already',
                $dependent->label(),
            ));
        }
    }

    /**
     * the row of the migration as this attempt begins it
     *
     * @param Entry|null $row the row before this attempt, null for none
     *
     * @throws InvalidMigrationFileException where the file cannot be read
     */
    private static function begun(
        MigrationFile $file,
        Target $target,
        ?Entry $row,
        Attempt $attempt,
    ): Entry {
        if (null === $row) {
            return Entry::begun(
                new EntryId($file->id(), $target),
                $attempt,
                $file->checksum(),
            );
        }

        return $row->begunAgain($attempt, $file->checksum());
    }

    /**
     * the row of a migration that failed, from the row it reached,
     * or a row of its own where it failed before it began one
     *
     * @param Entry|null $row the row the attempt reached, null for none
     */
    private function failed(
        MigrationFile $file,
        Target $target,
        ?Entry $row,
        Attempt $attempt,
        Outcome $outcome,
        Reason $error,
    ): Entry {
        if (null === $row) {
            return Entry::failedBeforeBegun(
                new EntryId($file->id(), $target),
                $attempt,
                self::checksumOrNull($file),
                $this->clock->now(),
                $outcome->durationMilliseconds,
                $error,
            );
        }

        return $row->failed(
            $attempt,
            $this->clock->now(),
            $outcome->durationMilliseconds,
            $error,
        );
    }

    /**
     * keeps the row of a migration that failed and drops its skip:
     * a condition that failed as it was asked no longer stands
     * by its last answer
     *
     * @throws DatabaseException
     */
    private function saveFailed(Entry $row): void
    {
        $this->skips->remove($row->id);
        $this->entries->save($row);
    }

    /**
     * what the migration came to: its outcome recorded in the history,
     * with what the ledger keeps of it, both or neither (`RunHistory`),
     * then its event published
     *
     * @param Closure(): void $keep keeps the row the migration ends with,
     *                              or its skip
     *
     * @param-immediately-invoked-callable $keep
     *
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the event throws
     */
    private function end(
        RunId $runId,
        Outcome $outcome,
        Closure $keep,
        Event $event,
    ): Outcome {
        $this->history->keep($runId, $outcome, $keep);
        $this->eventBus->publish($event);

        return $outcome;
    }

    private static function checksumOrNull(MigrationFile $file): ?Checksum
    {
        try {
            return $file->checksum();
        } catch (InvalidMigrationFileException) {
            return null;
        }
    }
}
