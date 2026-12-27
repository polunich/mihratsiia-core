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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Time;

/**
 * @internal the end of the time budget of work, as that of a job performed
 *           within the limits of a process,
 *           measured by a `Stopwatch` on the monotonic clock,
 *           so a change of the wall clock never ends or extends the work
 */
final readonly class Deadline
{
    /**
     * @param float|null $budgetNanoseconds null for no end;
     *                                      a budget past what an integer holds
     *                                      is one the clock never reaches
     */
    private function __construct(
        private Stopwatch $stopwatch,
        private ?float $budgetNanoseconds,
    ) {}

    /**
     * @param float|null $budgetSeconds null for no end
     */
    public static function after(
        MonotonicClock $clock,
        ?float $budgetSeconds,
    ): self {
        return new self(
            Stopwatch::start($clock),
            null === $budgetSeconds ? null : round($budgetSeconds * 1e9),
        );
    }

    public function hasPassed(): bool
    {
        if (null === $this->budgetNanoseconds) {
            return false;
        }

        $elapsedNanoseconds = $this->stopwatch->elapsedNanoseconds();

        return $elapsedNanoseconds >= $this->budgetNanoseconds;
    }

    /**
     * the time left of the budget, 0 once it is spent, null for no end
     */
    public function remainingSeconds(): ?float
    {
        if (null === $this->budgetNanoseconds) {
            return null;
        }

        $elapsedNanoseconds = $this->stopwatch->elapsedNanoseconds();

        return max(
            0.0,
            ($this->budgetNanoseconds - $elapsedNanoseconds) / 1e9,
        );
    }
}
