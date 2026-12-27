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

namespace Polunich\Mihratsiia\Core\App\Presentation\Cli;

use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * shows the copies of the core that plugins and themes bundle
 *
 * each plugin and theme that installs the core through Composer bundles a copy;
 * the site runs one, the newest it can run, chosen once the theme has loaded
 */
final class CoreCopyNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below the top-level namespace
     * of the core
     */
    public const string NAME = 'core-copy';

    /**
     * the commands by their names below the namespace,
     * each the class WP-CLI invokes
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'list' => ListCopies::class,
    ];
}
