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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Time;

use DateInterval;
use DateInvalidOperationException;
use DateMalformedIntervalStringException;
use DateTimeImmutable;
use LogicException;

/**
 * moments a whole number of seconds apart. PHP adds an interval of whole
 * seconds to any moment and subtracts it from any, as it is no relative one
 */
final readonly class Seconds
{
    /**
     * the seconds of a day of the clock of the core, which keeps UTC
     */
    public const int DAY = 86400;

    /**
     * @param int<0, max> $seconds
     *
     * @throws LogicException where PHP refuses the interval
     *                        or to subtract it
     */
    public static function before(
        DateTimeImmutable $time,
        int $seconds,
    ): DateTimeImmutable {
        try {
            return $time->sub(self::interval($seconds));
        } catch (DateInvalidOperationException $exception) {
            throw new LogicException(
                'PHP refused to subtract an interval of seconds, which is no relative one',
                0,
                $exception,
            );
        }
    }

    /**
     * @param int<0, max> $seconds
     *
     * @throws LogicException where PHP refuses the interval
     */
    public static function after(
        DateTimeImmutable $time,
        int $seconds,
    ): DateTimeImmutable {
        return $time->add(self::interval($seconds));
    }

    /**
     * @param int<0, max> $seconds
     *
     * @throws LogicException where PHP refuses the interval
     */
    private static function interval(int $seconds): DateInterval
    {
        try {
            return new DateInterval(sprintf('PT%dS', $seconds));
        } catch (DateMalformedIntervalStringException $exception) {
            throw new LogicException(
                sprintf('PHP refused an interval of %d seconds', $seconds),
                0,
                $exception,
            );
        }
    }
}
