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
 * @internal the time elapsed since it started, on the monotonic clock:
 *           the duration of work and its time budget (`Deadline`)
 *           are measured on it, the moments on the wall clock
 */
final readonly class Stopwatch
{
    private function __construct(
        private MonotonicClock $clock,
        private int $startNanoseconds,
    ) {}

    public static function start(MonotonicClock $clock): self
    {
        return new self($clock, $clock->nanoseconds());
    }

    public function elapsedNanoseconds(): int
    {
        return $this->clock->nanoseconds() - $this->startNanoseconds;
    }

    public function elapsedMilliseconds(): int
    {
        return intdiv($this->elapsedNanoseconds(), 1_000_000);
    }
}
