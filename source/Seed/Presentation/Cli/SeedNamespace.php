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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli;

use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Outcomes\OutcomeNamespace;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Refusals\RefusalNamespace;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * fills the tables of plugins and themes with data for development or tests
 *
 * a seed is a file of a plugin or theme that writes such data,
 * or data for a demonstration. it runs only where it is asked for,
 * by `run` or by code through `Core::seeder()`:
 * no migrate run, no new site and no check runs one.
 * a run is a job this process performs to its end. the history keeps it
 * with the origin `cli`, what each seed came to on each target
 * and which plugins and themes were refused.
 * data every site needs is no seed but a repeatable migration,
 * which `wp mihratsiia migration migrate` applies
 */
final class SeedNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below the top-level namespace of the core
     */
    public const string NAME = 'seed';

    /**
     * the commands by their names below the namespace, each the class
     * WP-CLI invokes
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'list'                 => ListSeeds::class,
        'run'                  => SeedSites::class,
        'create'               => CreateSeed::class,
        OutcomeNamespace::NAME => OutcomeNamespace::class,
        RefusalNamespace::NAME => RefusalNamespace::class,
    ];
}
