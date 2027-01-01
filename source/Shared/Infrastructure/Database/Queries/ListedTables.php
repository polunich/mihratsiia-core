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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries;

/**
 * @internal the tables a server lists, found by name as the server itself
 *           finds a table: one whose `lower_case_table_names` is not 0
 *           takes a name in any letters for the same table,
 *           and may list it in others than the statement that made it
 */
final readonly class ListedTables
{
    /**
     * @var array<string, true> by name, as they are compared
     */
    private array $names;

    /**
     * @param list<string> $names as the server lists them
     * @param bool $foldsCase whether the server takes a name in any letters
     * @param bool $isWhole whether a table that is not listed is not there
     */
    public function __construct(
        array $names,
        private bool $foldsCase,
        public bool $isWhole,
    ) {
        $this->names = array_fill_keys(
            array_map($this->compared(...), $names),
            true,
        );
    }

    public function has(string $name): bool
    {
        return isset($this->names[$this->compared($name)]);
    }

    private function compared(string $name): string
    {
        return $this->foldsCase ? strtolower($name) : $name;
    }
}
