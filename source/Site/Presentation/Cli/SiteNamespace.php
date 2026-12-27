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

namespace Polunich\Mihratsiia\Core\Site\Presentation\Cli;

use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * reads the sites of the network
 *
 * each site comes with what the modules of the core keep of it,
 * as the sites list of the REST API and the screen of the sites show it
 */
final class SiteNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below the top-level namespace
     * of the core
     */
    public const string NAME = 'site';

    /**
     * the commands by their names below the namespace,
     * each the class WP-CLI invokes
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'list' => ListSites::class,
        'get'  => GetSite::class,
    ];
}
