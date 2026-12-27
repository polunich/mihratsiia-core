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

/**
 * a command that prints rows of a kind (`Rows`), whose fields WP-CLI shows
 * below `## AVAILABLE FIELDS` in its help, those of the modules among them
 * (`AvailableFields`)
 */
interface Tabular
{
    /**
     * the rows it prints. a command declares the class of its rows
     * as the return type, which the reference reads the fields of
     *
     * @return Rows<mixed, mixed>
     */
    public function rows(): Rows;
}
