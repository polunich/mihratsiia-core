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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * one ledger row: one migration of one extension on one target.
 * a transition gives the row it leaves, which `Entries::save()` keeps whole
 */
final readonly class Entry
{
    /**
     * @param RunId|null $runId the run of the last attempt that ended,
     *                          or of the one that runs, none for a baseline
     * @param RunId|null $applyingRunId the migrate run that applied
     *                                  the migration whole, by which
     *                                  a rollback of that run finds the row;
     *                                  none where no run did, and once
     *                                  the migration is undone whole,
     *                                  begun again or marked deleted
     * @param string|null $progress the cursor a batched migration resumes at;
     *                              where a run applied it whole,
     *                              that its undoing does
     *
     * @throws InvalidArgumentException when no row holds
     *                                  the state (`State::isRecorded()`)
     */
    public function __construct(
        public EntryId $id,
        public State $state,
        public ?Checksum $checksum,
        public ?RunId $runId,
        public ?RunId $applyingRunId,
        public ?DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime,
        public int $durationMilliseconds,
        public ?Reason $error,
        public ?string $progress,
    ) {
        if (! $state->isRecorded()) {
            throw new InvalidArgumentException(
                sprintf(
                    'a row of the ledger records no state %s',
                    $state->value,
                ),
            );
        }
    }

    public static function baseline(
        EntryId $id,
        ?Checksum $checksum,
        DateTimeImmutable $applicationTime,
    ): self {
        return new self(
            $id,
            State::Baseline,
            $checksum,
            null,
            null,
            $applicationTime,
            $applicationTime,
            0,
            null,
            null,
        );
    }

    /**
     * a removed migration on a target its extension came to without it,
     * as the run of the attempt records it
     */
    public static function replaced(EntryId $id, Attempt $attempt): self
    {
        return new self(
            $id,
            State::Replaced,
            null,
            $attempt->runId,
            null,
            $attempt->startTime,
            $attempt->startTime,
            0,
            null,
            null,
        );
    }

    /**
     * the first attempt at a migration, applying
     */
    public static function begun(
        EntryId $id,
        Attempt $attempt,
        Checksum $checksum,
    ): self {
        return new self(
            $id,
            State::Running,
            $checksum,
            $attempt->runId,
            null,
            $attempt->startTime,
            null,
            0,
            null,
            null,
        );
    }

    /**
     * a migration that failed before it began,
     * as a file that cannot be loaded does
     */
    public static function failedBeforeBegun(
        EntryId $id,
        Attempt $attempt,
        ?Checksum $checksum,
        DateTimeImmutable $finishTime,
        int $durationMilliseconds,
        Reason $error,
    ): self {
        return new self(
            $id,
            State::Failed,
            $checksum,
            $attempt->runId,
            null,
            $attempt->startTime,
            $finishTime,
            $durationMilliseconds,
            $error,
            null,
        );
    }

    /**
     * the cursor the migration is applied on from, null where it starts anew:
     * once a run applied it whole, the cursor belongs to the steps
     * that undo it, and tells nothing of what is left to apply
     */
    public function applyingCursor(): ?string
    {
        return null === $this->applyingRunId ? $this->progress : null;
    }

    /**
     * whether something of the migration is left on the target that builds
     * on the migrations it needs (`State::reliesOnOthers()`)
     */
    public function reliesOnOthers(): bool
    {
        return $this->state->reliesOnOthers(
            hasRemains: null !== $this->applyingRunId
                || null !== $this->progress,
        );
    }

    /**
     * whether the migration was applied whole before it was marked deleted
     */
    public function isDeletedAfterApplied(): bool
    {
        return State::Deleted === $this->state && null === $this->progress;
    }

    /**
     * whether the migration was marked deleted while it was paused
     * between two of its steps, which leaves its cursor
     */
    public function isDeletedBetweenSteps(): bool
    {
        return State::Deleted === $this->state && null !== $this->progress;
    }

    /**
     * whether the migration was applied by the time the other one began.
     * a baseline began and ended as it was recorded
     */
    public function precedes(self $other): bool
    {
        return $this->state->isApplied()
            && null !== $this->finishTime
            && null !== $other->startTime
            && $this->finishTime->getTimestamp()
                <= $other->startTime->getTimestamp();
    }

    /**
     * this row taken over by a new attempt: a batched migration resumes
     * at its cursor, one undone in part starts anew
     */
    public function begunAgain(Attempt $attempt, Checksum $checksum): self
    {
        return new self(
            $this->id,
            State::Running,
            $checksum,
            $attempt->runId,
            null,
            $attempt->startTime,
            null,
            0,
            null,
            $this->applyingCursor(),
        );
    }

    /**
     * the attempt applied the migration whole: no cursor and no error is left
     */
    public function applied(
        DateTimeImmutable $finishTime,
        int $durationMilliseconds,
    ): self {
        return new self(
            $this->id,
            State::Applied,
            $this->checksum,
            $this->runId,
            $this->runId,
            $this->startTime,
            $finishTime,
            $durationMilliseconds,
            null,
            null,
        );
    }

    /**
     * this row taken over by a rollback before it calls the migration:
     * it tells of the attempt before until this one ends, but not of its error,
     * and keeps the cursor an earlier rollback left it at
     */
    public function rollingBack(): self
    {
        return new self(
            $this->id,
            State::RollingBack,
            $this->checksum,
            $this->runId,
            $this->applyingRunId,
            $this->startTime,
            $this->finishTime,
            $this->durationMilliseconds,
            null,
            $this->progress,
        );
    }

    /**
     * `down()` undid the migration whole: the row tells of that attempt alone,
     * and keeps no checksum, so its file may change or go
     */
    public function rolledBack(
        Attempt $attempt,
        DateTimeImmutable $finishTime,
        int $durationMilliseconds,
    ): self {
        return new self(
            $this->id,
            State::RolledBack,
            null,
            $attempt->runId,
            null,
            $attempt->startTime,
            $finishTime,
            $durationMilliseconds,
            null,
            null,
        );
    }

    /**
     * the migration applied and its file gone since:
     * the row keeps telling of the run that applied it
     */
    public function deleted(): self
    {
        return new self(
            $this->id,
            State::Deleted,
            $this->checksum,
            $this->runId,
            null,
            $this->startTime,
            $this->finishTime,
            $this->durationMilliseconds,
            $this->error,
            $this->progress,
        );
    }

    /**
     * a batched migration past one more step, applied or undone,
     * which a later attempt resumes after
     */
    public function progressed(string $cursor): self
    {
        return new self(
            $this->id,
            $this->state,
            $this->checksum,
            $this->runId,
            $this->applyingRunId,
            $this->startTime,
            $this->finishTime,
            $this->durationMilliseconds,
            $this->error,
            $cursor,
        );
    }

    /**
     * a batched migration the time limit stopped between its steps,
     * at the cursor it holds
     */
    public function paused(
        DateTimeImmutable $finishTime,
        int $durationMilliseconds,
    ): self {
        return new self(
            $this->id,
            State::Paused,
            $this->checksum,
            $this->runId,
            null,
            $this->startTime,
            $finishTime,
            $durationMilliseconds,
            $this->error,
            $this->progress,
        );
    }

    /**
     * the attempt threw: the row tells of it alone,
     * whichever attempt it told of before,
     * and keeps its checksum and, for the retry, its cursor.
     * a rollback that threw, or a migrate run that did so before it began,
     * leaves the run whose rollback goes on with what is left
     */
    public function failed(
        Attempt $attempt,
        DateTimeImmutable $finishTime,
        int $durationMilliseconds,
        Reason $error,
    ): self {
        return new self(
            $this->id,
            State::Failed,
            $this->checksum,
            $attempt->runId,
            $this->applyingRunId,
            $attempt->startTime,
            $finishTime,
            $durationMilliseconds,
            $error,
            $this->progress,
        );
    }
}
