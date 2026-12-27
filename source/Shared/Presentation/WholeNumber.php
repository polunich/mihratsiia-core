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

namespace Polunich\Mihratsiia\Core\Shared\Presentation;

/**
 * a whole number as a command or a request writes it: decimal digits alone,
 * so nothing else is read as one, a line break after them neither.
 * a number past `PHP_INT_MAX` is none as well: a cast gives `PHP_INT_MAX`
 * for each of them, so one of them would be read as another
 */
final class WholeNumber
{
    /**
     * the number from 1 on, none where the text writes no such number
     */
    public static function positive(string $text): ?int
    {
        return str_starts_with($text, '0') ? null : self::nonNegative($text);
    }

    /**
     * the number from 0 on, none where the text writes no such number
     */
    public static function nonNegative(string $text): ?int
    {
        if (1 !== preg_match('/^0*(?<digits>0|[1-9][0-9]*)$/D', $text, $match)) {
            return null;
        }

        $number = (int) $match['digits'];

        return $match['digits'] === (string) $number ? $number : null;
    }
}
