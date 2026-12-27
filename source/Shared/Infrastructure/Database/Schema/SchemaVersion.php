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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema;

/**
 * what the tables of a module stand at: the version of their definition,
 * and the lowest version of the core that may read and write them.
 * an upgrade that only adds leaves the lowest version of the core as it was,
 * since what older code writes stays valid; one that changes or removes
 * what older code reads or writes raises it, so older code refuses
 * the tables rather than misread or break them
 */
final readonly class SchemaVersion
{
    /**
     * @param int $version the version of the tables' definition, 1 or more
     * @param string $compatibleCoreVersion the lowest version of the core
     *                                      that may read and write the tables
     */
    public function __construct(
        public int $version,
        public string $compatibleCoreVersion,
    ) {}
}
