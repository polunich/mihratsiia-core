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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\Cli;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the fields a module adds to the rows WP-CLI prints of the items
 * of another module (`Rows`), as a module adds a relationship
 * to the resource of another over the REST API
 *
 * @template K the key it knows an item by
 */
interface Columns
{
    /**
     * the fields it adds, each with what it tells, in the order they show
     *
     * @return non-empty-array<string, string>
     */
    public static function fields(): array;

    /**
     * the values of its fields for each item, by the position of the key
     * of the item in `$keys`; an item it holds nothing of has none.
     * an implementation returns the closed array shape of its fields,
     * which the reference reads their types from
     *
     * @param list<K> $keys
     *
     * @return array<int, array<string, int|string|null>>
     *
     * @throws DatabaseException
     */
    public function of(array $keys): array;
}
