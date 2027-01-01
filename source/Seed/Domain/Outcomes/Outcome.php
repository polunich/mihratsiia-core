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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Outcomes;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what one seed came to on one target in a job, over every call of the job:
 * where it stands, what it logged and, for a failure, why
 *
 * @internal
 */
final readonly class Outcome
{
    /**
     * @param DateTimeImmutable $startTime when the job first ran the seed
     * @param DateTimeImmutable|null $finishTime when the seed completed
     *                                           or failed; null before
     * @param Reason|null $error why the seed failed; null where it did not
     * @param list<string> $messages the lines the seed logged, in the job
     *                               or, where a report tells of one call
     *                               of it, in that call
     */
    public function __construct(
        public SeedId $seedId,
        public Target $target,
        public State $state,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime = null,
        public ?Reason $error = null,
        public array $messages = [],
    ) {}

    /**
     * @internal
     */
    public static function begun(
        SeedId $seedId,
        Target $target,
        DateTimeImmutable $time,
    ): self {
        return new self($seedId, $target, State::Running, $time);
    }

    /**
     * the outcome as a later call of the job takes the seed on
     */
    public function takenOn(): self
    {
        return $this->become(State::Running);
    }

    /**
     * @param list<string> $messages the lines the call logged
     */
    public function paused(array $messages): self
    {
        return $this->become(State::Paused, messages: $messages);
    }

    /**
     * @param list<string> $messages the lines the call logged
     */
    public function completed(array $messages, DateTimeImmutable $time): self
    {
        return $this->become(State::Completed, $time, messages: $messages);
    }

    /**
     * @param list<string> $messages the lines the call logged
     */
    public function failed(
        array $messages,
        DateTimeImmutable $time,
        Reason $error,
    ): self {
        return $this->become(State::Failed, $time, $error, $messages);
    }

    /**
     * the outcome with the lines given in the place of those it has
     *
     * @param list<string> $messages
     */
    public function withMessages(array $messages): self
    {
        return new self(
            $this->seedId,
            $this->target,
            $this->state,
            $this->startTime,
            $this->finishTime,
            $this->error,
            $messages,
        );
    }

    /**
     * @param list<string> $messages those to follow the ones so far
     */
    private function become(
        State $state,
        ?DateTimeImmutable $finishTime = null,
        ?Reason $error = null,
        array $messages = [],
    ): self {
        return new self(
            $this->seedId,
            $this->target,
            $state,
            $this->startTime,
            $finishTime,
            $error,
            [...$this->messages, ...$messages],
        );
    }
}
