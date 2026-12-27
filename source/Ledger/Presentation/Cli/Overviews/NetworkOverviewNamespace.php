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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews;

use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * reads the migrations of the network at a glance
 *
 * the overview counts the sites by what their last checks found,
 * and the migrations of the network itself as they stand
 */
final class NetworkOverviewNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below its namespace
     */
    public const string NAME = 'network-overview';

    /**
     * the commands by their names below the namespace,
     * each the class WP-CLI invokes
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'get' => GetNetworkOverview::class,
    ];
}
