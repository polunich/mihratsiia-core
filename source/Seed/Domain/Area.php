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

namespace Polunich\Mihratsiia\Core\Seed\Domain;

/**
 * the area of the seeds, the owner of the names it gives the places
 * of the platform (`QualifiedName`)
 */
final readonly class Area
{
    /**
     * the namespace of the area's names, as `seed/run`;
     * written here alone, and every name of the area composes from it
     */
    public const string NAMESPACE_NAME = 'seed';

    private function __construct() {}
}
