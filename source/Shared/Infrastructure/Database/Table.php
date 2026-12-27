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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

/**
 * the full name of a table and the statement that creates it,
 * one definition the schema of its module and its adapter share
 */
final readonly class Table
{
    /**
     * @param literal-string $definition `CREATE TABLE IF NOT EXISTS %i (...)`,
     *                                   the name of the table in the first
     *                                   `%i`, that of each check
     *                                   and of the table each foreign key
     *                                   references in an `%i` after it
     * @param list<string> $identifiers the full names of the checks
     *                                  (`Connection::checkName()`)
     *                                  and of the tables referenced,
     *                                  in the order of their `%i`
     */
    public function __construct(
        public string $name,
        public string $definition,
        public array $identifiers = [],
    ) {}
}
