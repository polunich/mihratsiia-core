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

use wpdb;

/**
 * the tables of wordpress itself that the core reads
 */
final readonly class CoreTables
{
    public function __construct(
        private wpdb $database,
    ) {}

    /**
     * the name of the table of the sites of every network, null on a single
     * site, which has none
     */
    public function sites(): ?string
    {
        return is_multisite() ? $this->database->blogs : null;
    }

    /**
     * the name of the table of the networks, null on a single site,
     * which has none
     */
    public function networks(): ?string
    {
        return is_multisite() ? $this->database->site : null;
    }
}
