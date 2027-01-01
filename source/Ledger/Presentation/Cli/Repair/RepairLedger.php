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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Repair;

use Closure;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareRepair;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\MigrationOptions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\RequireExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;

/**
 * `wp mihratsiia migration repair`
 */
final readonly class RepairLedger
{
    /**
     * @param Closure(): PrepareRepair $prepareRepair
     * @param Closure(): PrepareNetworkRepair $prepareNetworkRepair
     * @param Closure(): Sites $sites
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private RequireExtensions $requireExtensions,
        private Closure $prepareRepair,
        private Closure $prepareNetworkRepair,
        private Closure $sites,
        private SiteFilterOption $siteFilterOption,
        private ExtensionOption $extensionOption,
        private Console $console,
        private ReportPrinter $reports,
    ) {}

    /**
     * makes the ledger agree with the migration files, running no migration
     *
     * an applied versioned file that changed gets its checksum realigned;
     * an applied file that is gone is marked deleted;
     * an applied file that cannot be read is refused, and so is a plugin
     * or theme whose extension id the ledger keeps for another one.
     * the rows of sites and networks that no longer exist are forgotten,
     * each told with how many migrations it had.
     * a migration is realigned or marked deleted on every target
     * of the network that applied it, whichever site the repair goes through:
     * the site only gives the files, and the line of the migration tells
     * how many targets it changed.
     * run it only once you know the change needs nothing applied again
     *
     * `--network-only` repairs the migrations of the installation
     * and of the network, and nothing of a site, those that no longer exist
     * included: each plugin or theme on the lowest site that registers it,
     * whichever site that is. a line names each site called,
     * unless it is this one alone
     *
     * the command changes nothing and fails where none of the sites covered
     * registers an extension that `--extension` names. where their last checks
     * found it on none of them, it checks the sites again before it decides
     *
     * ## OPTIONS
     *
     * [<migration>]
     * : one migration's name. default: every migration
     *
     * [--extension=<ids>]
     * : comma-separated extension ids. default: every one the site registers
     *
     * [--all-sites]
     * : repair through every site that is not blocked, each in its process
     *
     * [--site-filter=<filter>]
     * : the sites to repair through, as `site list --filter` takes them
     *
     * [--network-only]
     * : repair the migrations of the installation and of the network alone
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * ## EXIT STATUS
     *
     * * 0: every site the job covers was repaired
     * * 1: a file that cannot be read, a plugin or a theme was refused,
     *   the lock is held elsewhere, a site was not reached or failed,
     *   the job was stopped, an extension `--extension` names is registered
     *   on none of the sites covered, `--site-filter` is no filter
     *   of the sites or comes with `--all-sites`, `--network-only` comes
     *   with either, or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration repair
     *     wp mihratsiia migration repair 2026_01_01_000001_create_albums
     *     wp mihratsiia migration repair --network-only
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);

        ($this->startAndPerform)(
            $this->parameters(
                $options,
                $this->migrationName($args[0] ?? null),
            ),
            RepairReport::class,
            new RepairAnswerPrinter($this->console, $this->reports),
        );
    }

    /**
     * the repair through the sites the options name,
     * or that of the network alone over the sites the core chooses,
     * a failure to prepare either ending the command
     */
    private function parameters(
        Options $options,
        ?MigrationName $name,
    ): RepairParameters|RepairNetworkParameters {
        $migrationOptions = new MigrationOptions($options, $this->console);
        $limits           = new Limits($options->lockWaitSeconds());

        $extensionIds = $this->extensionOption->extensionIds($options);

        if ($migrationOptions->isNetworkOnly()) {
            $prepareRepair = ($this->prepareNetworkRepair)();

            return $this->requireExtensions->prepareJob(
                $extensionIds,
                null,
                PrepareNetworkRepair::REQUIREMENT,
                static fn(): RepairNetworkParameters
                    => $prepareRepair($extensionIds, $name, $limits),
            );
        }

        $siteFilter = $this->siteFilterOption->sites(
            $options,
            ($this->sites)()->servedId(),
        );

        $prepareRepair = ($this->prepareRepair)();

        return $this->requireExtensions->prepareJob(
            $extensionIds,
            SiteFields::covered($siteFilter),
            PrepareRepair::REQUIREMENT,
            static fn(): RepairParameters
                => $prepareRepair($siteFilter, $extensionIds, $name, $limits),
        );
    }

    private function migrationName(?string $name): ?MigrationName
    {
        try {
            return null === $name ? null : new MigrationName($name);
        } catch (InvalidArgumentException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }
}
