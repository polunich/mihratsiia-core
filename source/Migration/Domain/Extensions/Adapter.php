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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions;

use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

/**
 * runs a migration file written for another runner, unchanged.
 *
 * one that implements `MigrationWriter` as well writes the new files
 * of its extension in the format it reads
 *
 * @api
 */
interface Adapter
{
    /**
     * reads what a migration file returned as a migration of this runner
     *
     * @param mixed $value what the file returned when it was required
     *
     * @return Migration|Batched|null the migration in this runner's terms,
     *                                null when the value is not of the format
     *                                this adapter knows
     */
    public function adapt(
        mixed $value,
        MigrationFile $file,
    ): Migration|Batched|null;
}
