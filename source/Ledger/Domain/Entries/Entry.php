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
     * @param RunId|null $runId the run of the last attempt,
     *                          none for a baseline
     * @param string|null $progress the cursor a batched migration resumes at
     *
     * @throws InvalidArgumentException when no row holds
     *                                  the state (`State::isRecorded()`)
     */
    public function __construct(
        public EntryId $id,
        public State $state,
        public ?Checksum $checksum,
        public ?RunId $runId,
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
            $applicationTime,
            $applicationTime,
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
            $attempt->startTime,
            $finishTime,
            $durationMilliseconds,
            $error,
            null,
        );
    }

    /**
     * this row taken over by a new attempt: a batched migration resumes
     * at its cursor
     */
    public function begunAgain(Attempt $attempt, Checksum $checksum): self
    {
        return new self(
            $this->id,
            State::Running,
            $checksum,
            $attempt->runId,
            $attempt->startTime,
            null,
            0,
            null,
            $this->progress,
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
            $this->startTime,
            $finishTime,
            $durationMilliseconds,
            null,
            null,
        );
    }

    /**
     * this row taken over by a rollback before `down()` runs:
     * it keeps the migrate run that applied it, so a rollback of that run cut
     * off after `down()` finds it again
     */
    public function rollingBack(): self
    {
        return new self(
            $this->id,
            State::RollingBack,
            $this->checksum,
            $this->runId,
            $this->startTime,
            $this->finishTime,
            $this->durationMilliseconds,
            $this->error,
            $this->progress,
        );
    }

    /**
     * a batched migration past one more step,
     * which a later attempt resumes after
     */
    public function progressed(string $cursor): self
    {
        return new self(
            $this->id,
            $this->state,
            $this->checksum,
            $this->runId,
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
     * and keeps its checksum and the cursor of a batched migration
     * for the retry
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
            $attempt->startTime,
            $finishTime,
            $durationMilliseconds,
            $error,
            $this->progress,
        );
    }
}
