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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Creation;

/**
 * writes the contents of a new migration file in a format of its own.
 *
 * an adapter that implements it as well (`Extension::withAdapter()`)
 * has the new files of its extension written in the format it reads;
 * the files of every other extension are written in the core's own
 *
 * @api
 */
interface MigrationWriter
{
    /**
     * the whole contents of the file, as they are kept
     */
    public function contents(NewMigration $migration): string;
}
