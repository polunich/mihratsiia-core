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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli;

use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\DeleteJobs;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\GetJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\ListJobs;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\StopJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\PerformJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites\JobSiteNamespace;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * reads, performs, stops and deletes the jobs of the core
 *
 * a job is the work an operator or the code of a plugin
 * or a theme asked of the sites, of a kind a module of the core does.
 * the history keeps every job until it is deleted,
 * with the sites it reached and what each module keeps of it,
 * as the REST API and the screen of the jobs show them
 *
 * a command that starts a job performs it to its end in its own process,
 * and `perform` does so with a job left running.
 * no command takes one step of a job or starts one without performing it:
 * no time limit cuts a process of WP-CLI short, as it does a web request,
 * for which the REST API and the code API take a job a step at a time
 */
final class JobNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below the top-level namespace
     * of the core
     */
    public const string NAME = 'job';

    /**
     * the commands by their names below the namespace, each the class WP-CLI
     * invokes: what reads first, then what changes, then the group
     * that reads the sites of a job
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'list'                 => ListJobs::class,
        'get'                  => GetJob::class,
        'perform'              => PerformJob::class,
        'stop'                 => StopJob::class,
        'delete'               => DeleteJobs::class,
        JobSiteNamespace::NAME => JobSiteNamespace::class,
    ];
}
