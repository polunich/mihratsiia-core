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

namespace Polunich\Mihratsiia\Core\Shared\Domain;

use InvalidArgumentException;

/**
 * how long work may wait for the lock and how long it may go on:
 * work past its time limit starts nothing further,
 * and what each kind of work stops is its own to tell
 *
 * @api
 */
final readonly class Limits
{
    /**
     * the limits of a process that sets none: any wait for the lock and no time
     * limit, so a call narrowed to them keeps its own
     *
     * @internal
     */
    public static function unbounded(): self
    {
        return new self(PHP_INT_MAX);
    }

    /**
     * the limits of work a caller waits for: no wait for the lock, and nothing
     * started past half the wait, which leaves the other half to end
     * what was started before, so the answer comes back
     * before the caller gives up
     *
     * @throws InvalidArgumentException when the wait is not positive
     *
     * @internal
     */
    public static function forCallerWaiting(float $waitSeconds): self
    {
        if ($waitSeconds <= 0) {
            throw new InvalidArgumentException(
                sprintf(
                    'the wait of the caller is positive, %F given',
                    $waitSeconds,
                ),
            );
        }

        return new self(0, $waitSeconds / 2);
    }

    /**
     * @param int $lockWaitSeconds how long to wait for another process
     *                             to let go of the lock, 0 for not at all
     * @param float|null $timeLimitSeconds how long the work may go
     *                                     on before it starts nothing further,
     *                                     null for no limit
     *
     * @throws InvalidArgumentException when the wait is negative,
     *                                  or the time limit
     *                                  is not positive and finite
     *
     * @api
     */
    public function __construct(
        public int $lockWaitSeconds = 0,
        public ?float $timeLimitSeconds = null,
    ) {
        if ($lockWaitSeconds < 0) {
            throw new InvalidArgumentException(
                sprintf(
                    'the lock wait is not negative, %d given',
                    $lockWaitSeconds,
                ),
            );
        }

        if (
            null !== $timeLimitSeconds
            && ($timeLimitSeconds <= 0 || ! is_finite($timeLimitSeconds))
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'the time limit is positive and finite, %F given',
                    $timeLimitSeconds,
                ),
            );
        }
    }

    /**
     * these limits held within others: the shorter wait for the lock
     * and the earlier time limit, no time limit being the latest
     *
     * @internal
     */
    public function narrowedTo(self $bound): self
    {
        $timeLimits = array_filter(
            [$this->timeLimitSeconds, $bound->timeLimitSeconds],
            static fn(?float $seconds): bool => null !== $seconds,
        );

        return new self(
            min($this->lockWaitSeconds, $bound->lockWaitSeconds),
            [] === $timeLimits ? null : min($timeLimits),
        );
    }
}
