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
 * the types of the columns of the core's tables, and what each holds
 */
final class Column
{
    /**
     * what a `text` column holds at most, L < 2^16
     */
    public const int TEXT_CAPACITY_BYTES = 65535;

    public const int MEDIUMTEXT_CAPACITY_BYTES = 16777215;

    /**
     * the width of a column holding the value of a backed enum,
     * a byte per character: no narrower than the longest case
     * of each enum such a column keeps, as the tests of this class hold
     * every such column to its enum. a longer case needs every such column
     * of the tables already made widened
     */
    public const int ENUM_VALUE_CAPACITY_BYTES = 16;

    /**
     * the character set and collation of the columns of values validated
     * as ASCII: names, states, checksums.
     * a byte per character keeps a key of them
     * within the 767 bytes of the compact row format,
     * and the binary collation compares them byte by byte, case-sensitively.
     * latin1, not ASCII: `wpdb::get_table_charset()` takes a table
     * that mixes ASCII with another charset for ASCII,
     * and then refuses every byte past ASCII in its queries;
     * latin1 it leaves out of the count
     */
    public const string IDENTIFIER_CHARSET
        = 'CHARACTER SET latin1 COLLATE latin1_bin';

    private function __construct() {}
}
