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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Cli;

use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * runs a WP-CLI command in a process of its own, for one site.
 * the process reads what it is given on its standard input
 * and its standard output comes back; its standard error passes through,
 * so its warnings reach the operator as they come
 */
interface Launcher
{
    /**
     * @param list<string> $arguments the command and its arguments,
     *                                as `mihratsiia serve`
     * @param string $input what the process reads on its standard input
     *
     * @throws UnreachedException when no process could be started
     */
    public function launch(
        string $siteUrl,
        array $arguments,
        string $input,
    ): Launch;
}
