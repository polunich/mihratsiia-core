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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Files;

use Error;
use Throwable;

/**
 * the files the migrations of the extensions are kept in
 */
interface Files
{
    /**
     * @return list<string>|null the path of every entry directly
     *                           in the directory that is no directory,
     *                           hidden ones included, in no order,
     *                           joined to the directory by one separator;
     *                           null where no directory can be read at the path
     */
    public function inDirectory(string $directory): ?array;

    /**
     * the bytes of the file as they are, null where no file can be read
     * at the path
     */
    public function contents(string $path): ?string;

    /**
     * what the file returns when PHP requires it. a file that declared
     * a named class, interface, trait, enum or function when it was first
     * required is not required again in this process: what it returned,
     * or what it threw, is given again, since a second require would declare
     * them again, a fatal error no catch sees. so a file of such a format gives
     * one instance for the whole process. any other file is required each time,
     * so a file that returns an object gives a fresh one
     *
     * @throws Error where the file cannot be opened
     * @throws Throwable whatever the file throws
     */
    public function value(string $path): mixed;
}
