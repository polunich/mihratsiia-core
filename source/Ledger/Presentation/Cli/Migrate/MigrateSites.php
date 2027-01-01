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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrate;

use Closure;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\MigrationOptions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\RequireExtensions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ShowStatus;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;

/**
 * `wp mihratsiia migration migrate`
 */
final readonly class MigrateSites
{
    /**
     * @param Closure(): Sites $sites
     * @param Closure(): PrepareMigrateRun $prepareMigrateRun
     * @param Closure(): PrepareNetworkMigrateRun $prepareNetworkMigrateRun
     * @param ShowStatus $status what a dry run reads
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private RequireExtensions $requireExtensions,
        private Closure $prepareMigrateRun,
        private Closure $prepareNetworkMigrateRun,
        private ShowStatus $status,
        private Closure $sites,
        private SiteFilterOption $siteFilterOption,
        private ExtensionOption $extensionOption,
        private Console $console,
        private Printer $printer,
        private ReportPrinter $reports,
    ) {}

    /**
     * applies every outstanding migration
     *
     * a call of a site that reaches `--time-limit` starts no migration more
     * and pauses a batched one after its step.
     * once the job called every other site, it calls this one again, as long
     * as each call applies a migration or takes a batched one a step further
     *
     * `--network-only` applies what is outstanding on the installation
     * and on the network, and nothing of a site: each plugin or theme
     * on the lowest site that registers it and does not refuse it,
     * whichever site that is.
     * a line names each site called, unless it is this one alone
     *
     * the command applies nothing and fails where none of the sites covered
     * runs an extension that `--extension` names. where their last checks
     * found it on none of them, it checks the sites again before it decides
     *
     * ## OPTIONS
     *
     * [--extension=<ids>]
     * : comma-separated extension ids. default: every one the site registers
     *
     * [--all-sites]
     * : migrate every site that is not blocked, each in its own process
     *
     * [--site-filter=<filter>]
     * : the sites to migrate, as `site list --filter` takes them
     *
     * [--network-only]
     * : apply the migrations of the installation and of the network alone
     *
     * [--dry-run]
     * : list what would be applied or is held back, applying nothing
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * [--time-limit=<seconds>]
     * : in one call of a site, start no migration past this many seconds
     *
     * ## EXIT STATUS
     *
     * * 0: every site the job covers applied what it had to;
     *   with `--dry-run`, every site was read
     * * 1: a migration failed, a plugin, a theme or a migration was refused,
     *   the lock is held elsewhere, a site was not reached or failed,
     *   a call of a site reached the time limit before it applied
     *   a migration or took a batched one a step further, the job
     *   was stopped, an extension `--extension` names runs on none
     *   of the sites covered, `--site-filter` is no filter of the sites
     *   or comes with `--all-sites`, `--network-only` comes with either,
     *   or the command could not start: the lines above tell why;
     *   with `--dry-run`, a site was not reached,
     *   or the command could not start
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration migrate --all-sites
     *     wp mihratsiia migration migrate --extension=gallery --dry-run
     *     wp mihratsiia migration migrate --network-only
     *     wp mihratsiia migration migrate --url=example.org/shop/
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options          = new Options($assocArgs, $this->console);
        $migrationOptions = new MigrationOptions($options, $this->console);

        if ($migrationOptions->isNetworkOnly()) {
            $this->migrateNetwork($options, $migrationOptions);
        } else {
            $this->migrateSites($options, $migrationOptions);
        }
    }

    private function migrateSites(
        Options $options,
        MigrationOptions $migrationOptions,
    ): void {
        $extensionIds = $this->extensionOption->extensionIds($options);
        $siteFilter   = $this->siteFilterOption->sites(
            $options,
            ($this->sites)()->servedId(),
        );
        $covered = SiteFields::covered($siteFilter);

        if ($migrationOptions->isDryRun()) {
            ($this->requireExtensions)(
                $extensionIds,
                $covered,
                PrepareMigrateRun::REQUIREMENT,
            );
            $this->listOfSites($options);

            return;
        }

        $prepareRun = ($this->prepareMigrateRun)();
        $limits     = $options->limits();

        $this->perform($this->requireExtensions->prepareJob(
            $extensionIds,
            $covered,
            PrepareMigrateRun::REQUIREMENT,
            static fn(): MigrateParameters
                => $prepareRun($siteFilter, $extensionIds, $limits),
        ));
    }

    /**
     * the installation and the network alone,
     * each extension on a site that the core chooses
     */
    private function migrateNetwork(
        Options $options,
        MigrationOptions $migrationOptions,
    ): void {
        $extensionIds = $this->extensionOption->extensionIds($options);

        if ($migrationOptions->isDryRun()) {
            ($this->requireExtensions)(
                $extensionIds,
                null,
                PrepareNetworkMigrateRun::REQUIREMENT,
            );
            $this->listOfNetwork($options);

            return;
        }

        $prepareRun = ($this->prepareNetworkMigrateRun)();
        $limits     = $options->limits();

        $this->perform($this->requireExtensions->prepareJob(
            $extensionIds,
            null,
            PrepareNetworkMigrateRun::REQUIREMENT,
            static fn(): MigrateNetworkParameters
                => $prepareRun($extensionIds, $limits),
        ));
    }

    private function perform(
        MigrateParameters|MigrateNetworkParameters $parameters,
    ): void {
        ($this->startAndPerform)(
            $parameters,
            MigrateReport::class,
            new MigrateAnswerPrinter($this->reports),
        );
    }

    /**
     * the dry run over the network:
     * what a migrate run would apply, applying nothing
     */
    private function listOfNetwork(Options $options): void
    {
        $status = $this->status->ofNetwork($options)->status;

        $this->reports->refusals($status->refusals);
        $this->console->success($this->list($status));
    }

    /**
     * the dry run over the sites
     */
    private function listOfSites(Options $options): void
    {
        $gathered = $this->status->gathered($options);

        foreach ($gathered->unreachedReasons as $reason) {
            $this->console->warning($this->printer->reason($reason));
        }

        $this->reports->refusals($gathered->status->refusals);

        $summary = $this->list($gathered->status);

        if ([] !== $gathered->unreachedReasons) {
            $this->console->fail(
                sprintf(
                    '%s; %d site(s) not reached',
                    $summary,
                    count($gathered->unreachedReasons),
                ),
            );
        }

        $this->console->success($summary);
    }

    /**
     * a line for each migration a run would apply, in its order,
     * then for each outstanding one it would leave behind a refusal
     *
     * @return string how many there are
     */
    private function list(Status $status): string
    {
        $applied  = $status->plannedEntries();
        $heldBack = $status->heldBackEntries();

        $this->listEach('would apply', $applied);
        $this->listEach('held back', $heldBack);

        $summary = sprintf(
            '%d migration(s) outstanding',
            count($applied) + count($heldBack),
        );

        return [] === $heldBack
            ? $summary
            : sprintf('%s, %d of them held back', $summary, count($heldBack));
    }

    /**
     * @param list<StatusEntry> $entries
     */
    private function listEach(string $verb, array $entries): void
    {
        foreach ($entries as $entry) {
            $this->console->log(
                sprintf(
                    '%-11s  %s  %s',
                    $verb,
                    $entry->id->migrationId->label(),
                    $entry->id->target->label(),
                ),
            );
        }
    }
}
