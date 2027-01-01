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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Creation;

use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;

/**
 * the name of a new versioned migration, `<date>_<number>_<words>`,
 * which sorts after every one its extension has: the names are the order
 * the migrations apply in. the date is the day it is created in UTC,
 * the same for authors in every time zone, or that of the last migration
 * where it is later; where no number is left after the last one on its date,
 * the day after it
 */
final readonly class NextName
{
    private const string DATE_FORMAT = 'Y_m_d';

    /**
     * the characters of a date of `DATE_FORMAT`, a year of four digits
     */
    private const int DATE_LENGTH = 10;

    /**
     * the digits of the time a migration of laravel has in the same place,
     * so the names of both sort together
     */
    private const int NUMBER_LENGTH = 6;

    private function __construct() {}

    /**
     * @param DateTimeImmutable $now the moment it is created, in UTC
     * @param MigrationId|null $last the versioned migration
     *                               of the extension whose name sorts last,
     *                               null where it has none
     *
     * @throws InvalidArgumentException when the name is too long
     *                                  (`MigrationName`)
     * @throws InvalidMigrationFileException when no name sorts after the last
     */
    public static function of(
        NameWords $words,
        DateTimeImmutable $now,
        ?MigrationId $last,
    ): MigrationName {
        return new MigrationName(
            self::prefix($now->format(self::DATE_FORMAT), $last)
                . '_' . $words->value,
        );
    }

    /**
     * the date and the number
     *
     * @throws InvalidMigrationFileException
     */
    private static function prefix(string $today, ?MigrationId $last): string
    {
        if (null === $last) {
            return self::firstOf($today);
        }

        $name = $last->migrationName->value;
        $date = substr($name, 0, self::DATE_LENGTH);

        if (strcmp($date, $today) < 0) {
            return self::firstOf($today);
        }

        $number = self::numberAfter(substr($name, self::DATE_LENGTH + 1));

        if (null === $number) {
            return self::firstOf(self::dayAfter($date, $last));
        }

        return $date . '_' . $number;
    }

    private static function firstOf(string $date): string
    {
        return $date . '_'
            . str_pad('1', self::NUMBER_LENGTH, '0', STR_PAD_LEFT);
    }

    /**
     * a number that sorts after what follows the date of a name.
     * the names compare as text: digits sort before letters and `_`,
     * so a number of fewer digits, as in `01_a`, is passed by its next one
     * with zeros after it, `020000`
     *
     * @return string|null null where none does: no digit starts the text,
     *                     or every one is a 9
     */
    private static function numberAfter(string $text): ?string
    {
        $length = strspn($text, '0123456789', 0, self::NUMBER_LENGTH);
        $digits = substr($text, 0, $length);

        if ('' === trim($digits, '9')) {
            return null;
        }

        $next = str_pad(
            (string) ((int) $digits + 1),
            $length,
            '0',
            STR_PAD_LEFT,
        );

        return str_pad($next, self::NUMBER_LENGTH, '0');
    }

    /**
     * @throws InvalidMigrationFileException when the date is none
     *                                       of the calendar, as `2026_02_30`,
     *                                       or the last a name can have
     */
    private static function dayAfter(string $date, MigrationId $last): string
    {
        [$year, $month, $day] = array_map(intval(...), explode('_', $date));

        if (! checkdate($month, $day, $year)) {
            throw InvalidMigrationFileException::noLaterName($last);
        }

        // PHP reads a day past the end of its month as one of the next
        $next = new DateTimeImmutable('@0')
            ->setDate($year, $month, $day + 1)
            ->format(self::DATE_FORMAT);

        if (self::DATE_LENGTH !== strlen($next)) {
            throw InvalidMigrationFileException::noLaterName($last);
        }

        return $next;
    }
}
