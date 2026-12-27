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

namespace Polunich\Mihratsiia\Core\Migration\Domain;

/**
 * the area of the versioned migrations, which the modules migration
 * and ledger make up as one owner of the names it gives the places
 * of the platform (`QualifiedName`)
 */
final readonly class Area
{
    /**
     * the namespace of the area's names, as `migration/check`;
     * written here alone, and every name of the area composes from it
     */
    public const string NAMESPACE_NAME = 'migration';

    private function __construct() {}
}
