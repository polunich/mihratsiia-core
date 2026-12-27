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

use WP_CLI\Dispatcher\CommandNamespace as WpCliCommandNamespace;

/**
 * a namespace of WP-CLI that names what lies below it,
 * so the commands are registered and documented from one list:
 * a namespace of its own,
 * which names its own, or a command, the class WP-CLI invokes
 */
abstract class CommandNamespace extends WpCliCommandNamespace
{
    /**
     * the namespaces and commands below it by their words, in the order
     * the reference shows them
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [];
}
