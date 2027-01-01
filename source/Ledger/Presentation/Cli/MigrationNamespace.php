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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli;

use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Extensions\ForgetExtension;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Extensions\HandOverExtension;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrate\MigrateSites;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\CreateMigration;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ShowStatus;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\CheckSites;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\NetworkOverviewNamespace;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\SiteOverviewNamespace;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Repair\RepairLedger;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\RollBack\RollBackRun;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\OutcomeNamespace;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\RunNamespace;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;

/**
 * applies, inspects and creates the database migrations of plugins and themes
 *
 * a process works for the network and for its own site, the one `--url` names:
 * a site migration runs where the code of its site is loaded. a migrate run,
 * a check, a repair, a rollback, a hand-over and a forget are jobs
 * this process performs to their end, recorded in the history
 * with the origin `cli`; `--all-sites` makes the job cover every site
 * WordPress does not block, as `is_blocked` of `wp mihratsiia site list`
 * tells, and `--network-only` makes a migrate run or a repair cover
 * the installation and the network alone,
 * through the sites that register their migrations.
 * a site WordPress blocks, archived, spam or deleted, is served
 * where `--url` or `--site-filter` names it. each other site is served
 * by a process of its own, one after another, as `wp core update-db --network`
 * does. this process prints what each site did. creating a migration writes
 * its file and is no job
 */
final class MigrationNamespace extends CommandNamespace
{
    /**
     * the word the group is known by below the top-level namespace
     * of the core
     */
    public const string NAME = 'migration';

    /**
     * the commands by their names below the namespace, each the class
     * WP-CLI invokes: what reads first, then what an operator changes,
     * then what the author of an extension creates, then the groups,
     * which read the overviews and the history
     *
     * @var array<string, class-string>
     */
    public const array SUBCOMMANDS = [
        'status'                       => ShowStatus::class,
        'check'                        => CheckSites::class,
        'migrate'                      => MigrateSites::class,
        'repair'                       => RepairLedger::class,
        'rollback'                     => RollBackRun::class,
        'hand-over'                    => HandOverExtension::class,
        'forget'                       => ForgetExtension::class,
        'create'                       => CreateMigration::class,
        NetworkOverviewNamespace::NAME => NetworkOverviewNamespace::class,
        SiteOverviewNamespace::NAME    => SiteOverviewNamespace::class,
        RunNamespace::NAME             => RunNamespace::class,
        OutcomeNamespace::NAME         => OutcomeNamespace::class,
    ];
}
