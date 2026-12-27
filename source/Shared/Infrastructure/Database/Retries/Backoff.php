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
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Stopwatch;
use Random\Randomizer;

/**
 * how a statement or a unit of work runs again after a deadlock.
 * the server undoes one side of a deadlock and lets the other finish,
 * so the run after it rarely meets one;
 * each run again follows a pause of a random time between none
 * and a ceiling ("full jitter"), so the sessions a deadlock set
 * against each other do not meet again at the same moment.
 * the ceiling of the first pause is the time the failed run took,
 * which tells how long such work holds what it locks where it runs,
 * and it doubles before each run after it,
 * as TCP backs off the timer it set from a time it measured (RFC 6298, 5.5).
 * the runs end at `MAXIMUM_RUN_COUNT`,
 * and none starts past the time limit of the process, counted from the first
 */
final readonly class Backoff
{
    /**
     * the runs a statement gets where each one ends in a deadlock,
     * and the runs a unit of work gives its work for the same reason:
     * the first and as many again as a replica of mysql runs a transaction
     * that a deadlock rolled back (`replica_transaction_retries`,
     * 10 by default). where every run met a deadlock,
     * the cause is one that another run does not remove
     */
    public const int MAXIMUM_RUN_COUNT = 11;

    /**
     * @var Closure(int<0, max>): void
     */
    private Closure $sleep;

    /**
     * @param MonotonicClock $clock what the runs and the pauses
     *                              are measured on
     * @param Closure(): Limits $processLimits the limits of this process,
     *                                         as they stand at a pause
     * @param Closure(int<0, max>): void|null $sleep waits the microseconds
     *                                               given, `usleep()` for null
     */
    public function __construct(
        private MonotonicClock $clock,
        private Closure $processLimits,
        private Randomizer $randomizer = new Randomizer(),
        ?Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? usleep(...);
    }

    /**
     * the runs of one statement or unit of work,
     * the first of which starts as this is called
     */
    public function start(): Retries
    {
        return new Retries(
            Stopwatch::start($this->clock),
            $this->processLimits,
            $this->randomizer,
            $this->sleep,
        );
    }
}
