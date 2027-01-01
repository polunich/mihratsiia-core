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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\Cli;

use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;

/**
 * the lines a command prints of the file it created, in english,
 * as every other line of the commands and of WP-CLI itself
 */
final readonly class CreatedFilePrinter
{
    public function __construct(
        private Console $console,
    ) {}

    /**
     * @param bool $isDirectoryCreated whether the directory of the file
     *                                 was missing and was made with it
     */
    public function print(string $path, bool $isDirectoryCreated): void
    {
        if ($isDirectoryCreated) {
            $this->console->log(
                sprintf(
                    'the directory %s was missing and was created',
                    dirname($path),
                ),
            );
        }

        $this->console->success(sprintf('created %s', $path));
    }
}
