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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use UnexpectedValueException;

/**
 * the members that the parameters of a job of any kind keep in its row:
 * writes and reads the limits, and reads text, integers and booleans,
 * each by its type and never converted
 *
 * @internal
 */
final class StoredMembers
{
    private function __construct() {}

    /**
     * @return array{lockWaitSeconds: int, timeLimitSeconds: float|null}
     */
    public static function limits(Limits $limits): array
    {
        return [
            'lockWaitSeconds'  => $limits->lockWaitSeconds,
            'timeLimitSeconds' => $limits->timeLimitSeconds,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function limitsOf(mixed $stored): Limits
    {
        $lockWait = is_array($stored)
            ? ($stored['lockWaitSeconds'] ?? null)
            : null;
        $timeLimit = is_array($stored)
            ? ($stored['timeLimitSeconds'] ?? null)
            : null;

        if (
            ! is_int($lockWait)
            || (null !== $timeLimit && ! is_int($timeLimit) && ! is_float(
                $timeLimit,
            ))
        ) {
            throw new UnexpectedValueException(
                'the limits of a job are not ones a job keeps',
            );
        }

        return new Limits(
            $lockWait,
            null === $timeLimit ? null : (float) $timeLimit,
        );
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function text(mixed $stored): string
    {
        if (! is_string($stored)) {
            throw new UnexpectedValueException(
                'a member of the parameters of a job is no text',
            );
        }

        return $stored;
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function integer(mixed $stored): int
    {
        if (! is_int($stored)) {
            throw new UnexpectedValueException(
                'a member of the parameters of a job is no whole number',
            );
        }

        return $stored;
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function boolean(mixed $stored): bool
    {
        if (! is_bool($stored)) {
            throw new UnexpectedValueException(
                'a member of the parameters of a job is no true or false',
            );
        }

        return $stored;
    }
}
