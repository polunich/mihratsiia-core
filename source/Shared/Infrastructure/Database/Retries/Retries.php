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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Retries;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;
use Random\Randomizer;

/**
 * the runs of one statement or unit of work that deadlocks,
 * and the pauses between them, by the rules of `Backoff`
 */
final class Retries
{
    /**
     * the runs that started, the first among them
     */
    private int $runCount = 1;

    /**
     * the ceiling of the last pause, null before the first
     */
    private ?int $ceilingNanoseconds = null;

    /**
     * @param Stopwatch $stopwatch started as the first run starts
     * @param Closure(): Limits $processLimits
     * @param Closure(int<0, max>): void $sleep waits the microseconds given
     */
    public function __construct(
        private readonly Stopwatch $stopwatch,
        private readonly Closure $processLimits,
        private readonly Randomizer $randomizer,
        private readonly Closure $sleep,
    ) {}

    /**
     * pauses after a run that a deadlock ended, before the next one
     *
     * @return bool whether the next run is to start: not after the last run,
     *              nor where the pause would end past the time limit
     *              of the process, and then it does not pause
     */
    public function pauseBeforeNextRun(): bool
    {
        if (Backoff::MAXIMUM_RUN_COUNT === $this->runCount) {
            return false;
        }

        $elapsedNanoseconds       = $this->stopwatch->elapsedNanoseconds();
        $this->ceilingNanoseconds = null === $this->ceilingNanoseconds
            ? $elapsedNanoseconds
            : 2 * $this->ceilingNanoseconds;
        $pauseNanoseconds = $this->randomizer->getInt(
            0,
            $this->ceilingNanoseconds,
        );

        $nextStartNanoseconds = $elapsedNanoseconds + $pauseNanoseconds;

        if ($this->isPastTheTimeLimit($nextStartNanoseconds)) {
            return false;
        }

        ($this->sleep)(intdiv($pauseNanoseconds, 1000));
        ++$this->runCount;

        return true;
    }

    /**
     * whether a moment, counted from the first run,
     * is past the time limit of the process; none is where it sets none
     */
    private function isPastTheTimeLimit(int $nanoseconds): bool
    {
        $timeLimitSeconds = ($this->processLimits)()->timeLimitSeconds;

        return null !== $timeLimitSeconds
            && $nanoseconds >= $timeLimitSeconds * 1e9;
    }
}
