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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

use DateTimeImmutable;
use DateTimeZone;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * a moment in a `DATETIME` column, which keeps no time zone: UTC,
 * written and read here alone
 */
final class Moment
{
    private const string FORMAT = 'Y-m-d H:i:s';

    private function __construct() {}

    public static function toColumn(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(self::utc())->format(self::FORMAT);
    }

    /**
     * `!` keeps the current time out of the fields the text lacks.
     * the text must also write back the same: `createFromFormat()` turns
     * february 30 into a day of march rather than failing
     *
     * @throws DatabaseException when the text is no moment of the format
     */
    public static function fromColumn(string $text): DateTimeImmutable
    {
        $moment = DateTimeImmutable::createFromFormat(
            '!' . self::FORMAT,
            $text,
            self::utc(),
        );

        if (false === $moment || $moment->format(self::FORMAT) !== $text) {
            throw new DatabaseException(
                sprintf(
                    'a time column of the tables of the Mihratsiia core holds "%s", which is no time',
                    $text,
                ),
            );
        }

        return $moment;
    }

    private static function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }
}
