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

use Polunich\Mihratsiia\Core\Job\Presentation\Cli\JobNamespace;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobRows;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites\JobSiteRows;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\MigrationNamespace;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\StatusSummaryColumns;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\JobCountColumns;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\JobSiteCountColumns;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\SeedNamespace;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteNamespace;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteRows;

/**
 * the commands of the core
 *
 * each kind of work has a group of its own, `migration` for the migrations
 * of the plugins and themes, `seed` for the data they fill their tables with,
 * `job` for the jobs that carry that work out,
 * `site` for the sites of the network and what each module keeps of them,
 * `core-copy` for the copies of the core they bundle;
 * `uninstall` drops what the core keeps, all of it at once;
 * `serve` is the command a process of another site answers by,
 * which the core runs itself
 */
final class TopLevelNamespace extends CommandNamespace
{
    /**
     * the word after `wp`, the top-level namespace of the core's commands
     */
    public const string NAME = 'mihratsiia';

    /**
     * the groups of work and the commands by their words, in the order
     * the reference shows them; `serve` is registered apart,
     * as no operator runs it
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        MigrationNamespace::NAME => MigrationNamespace::class,
        SeedNamespace::NAME      => SeedNamespace::class,
        JobNamespace::NAME       => JobNamespace::class,
        SiteNamespace::NAME      => SiteNamespace::class,
        CoreCopyNamespace::NAME  => CoreCopyNamespace::class,
        'uninstall'              => Uninstall::class,
    ];

    /**
     * the fields each module adds to the rows of another (`Rows`),
     * by the class of the rows, in the order they show: the core builds
     * the columns of each class listed, and the reference documents them
     *
     * @var array<
     *     class-string<Rows<mixed, mixed>>,
     *     list<class-string<Columns<mixed>>>
     * >
     */
    public const array COLUMNS = [
        JobRows::class     => [JobCountColumns::class],
        JobSiteRows::class => [JobSiteCountColumns::class],
        SiteRows::class    => [StatusSummaryColumns::class],
    ];
}
