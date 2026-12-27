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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Lock;

use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;

/**
 * @internal one wait for the locks that work takes one after another:
 *           each is waited for as long as the ones before it left
 */
final readonly class LockWait
{
    private function __construct(
        private int $seconds,
        private Stopwatch $stopwatch,
    ) {}

    /**
     * @param int $seconds how long to wait in all, 0 for not at all
     */
    public static function start(MonotonicClock $clock, int $seconds): self
    {
        return new self($seconds, Stopwatch::start($clock));
    }

    /**
     * what is left of the wait in whole seconds, as a lock takes it,
     * a second begun counted as left
     */
    public function remainingSeconds(): int
    {
        $elapsedSeconds = intdiv($this->stopwatch->elapsedMilliseconds(), 1000);

        return max(0, $this->seconds - $elapsedSeconds);
    }
}
