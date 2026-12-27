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
 * the personal data of a user as core's personal data exporters take it,
 * which the exporter of each module that keeps records of a user writes
 */
final class PersonalData
{
    /**
     * the records a page of an export lists at most,
     * so that a page ends within the time limit of its request:
     * as many as core's own exporter of comments lists
     */
    public const int PAGE_SIZE = 500;

    private function __construct() {}

    /**
     * the data of one exported item: a pair for each value there is,
     * what a record does not have left out rather than told empty
     *
     * @param array<string, string|null> $values by the name core
     *                                           shows beside each
     *
     * @return list<array{name: string, value: string}>
     */
    public static function pairs(array $values): array
    {
        $pairs = [];

        foreach ($values as $name => $value) {
            if (null !== $value) {
                $pairs[] = ['name' => (string) $name, 'value' => $value];
            }
        }

        return $pairs;
    }
}
