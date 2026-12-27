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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs;

use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * reads the runs of the history
 *
 * a run is one step of a job that changed the ledger, or set out to:
 * a migrate run, a repair, a rollback, a hand-over or a forget.
 * the history keeps it as long as its job,
 * which `wp mihratsiia job delete` deletes
 */
final class RunNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below its namespace
     */
    public const string NAME = 'run';

    /**
     * the commands by their names below the namespace,
     * each the class WP-CLI invokes
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'list' => ListRuns::class,
        'get'  => GetRun::class,
    ];
}
