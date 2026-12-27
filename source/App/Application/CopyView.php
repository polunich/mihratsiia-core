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

namespace Polunich\Mihratsiia\Core\App\Application;

use Polunich\Mihratsiia\Core\App\Domain\Copy;
use Polunich\Mihratsiia\Core\App\Domain\Standing;

/**
 * a copy of the core on the site as every interface tells it:
 * what the selection made of it, and whether it is as new as the tables need
 *
 * @internal
 */
final readonly class CopyView
{
    /**
     * @param bool $canUseTables false for a copy older
     *                           than the lowest version of the core the tables
     *                           of the installation need:
     *                           where the site runs it, the core refuses
     *                           to use them; true for any other copy,
     *                           and for every copy where no tables were made
     */
    public function __construct(
        public Copy $copy,
        public Standing $standing,
        public bool $canUseTables,
    ) {}
}
