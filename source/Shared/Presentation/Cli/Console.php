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
 * where the commands write, so they run apart from WP-CLI's static
 * output in tests
 */
interface Console
{
    public function log(string $message): void;

    public function success(string $message): void;

    public function warning(string $message): void;

    /**
     * ends the command with exit code 1
     */
    public function fail(string $message): never;

    /**
     * prints the rows in the format and the fields of the output,
     * and ends the command where the output names a field the rows
     * do not have
     *
     * @param list<array<string, scalar|null>> $rows
     * @param list<string> $fields the fields of the rows, in their order
     */
    public function items(Output $output, array $rows, array $fields): void;

    /**
     * ends the command unless the operator agrees or `$isConfirmed`
     * already says so
     */
    public function confirm(string $question, bool $isConfirmed): void;
}
