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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations;

use Closure;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\PlanNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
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
     * @param Closure(): PlanNetworkMigrateRun $planNetworkMigrateRun
     * @param ShowStatus $status what a dry run reads
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $planNetworkMigrateRun,
        private ShowStatus $status,
        private Closure $sites,
        private SiteFilterOption $siteFilterOption,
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
     *   was stopped, `--site-filter` is no filter of the sites or comes
     *   with `--all-sites`, `--network-only` comes with either,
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
        $options = new Options($assocArgs, $this->console);

        if (new MigrationOptions($options, $this->console)->isDryRun()) {
            $this->listOutstanding($options);

            return;
        }

        ($this->startAndPerform)(
            $this->parameters($options),
            MigrateReport::class,
            new MigrateAnswerPrinter($this->reports),
        );
    }

    /**
     * the run over the sites the options name,
     * or that of the network alone over the sites the core chooses,
     * a failure of the choice ending the command
     */
    private function parameters(
        Options $options,
    ): MigrateParameters|MigrateNetworkParameters {
        $migrationOptions = new MigrationOptions($options, $this->console);

        if (! $migrationOptions->isNetworkOnly()) {
            return new MigrateParameters(
                $this->siteFilterOption->sites(
                    $options,
                    ($this->sites)()->ownId(),
                ),
                $migrationOptions->extensionIds(),
                $options->limits(),
            );
        }

        try {
            return ($this->planNetworkMigrateRun)()(
                $migrationOptions->extensionIds(),
                $options->limits(),
            );
        } catch (
            InvalidExtensionException
            |ListenerFailedException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }
    }

    /**
     * the dry run: what a migrate run would apply, applying nothing
     */
    private function listOutstanding(Options $options): void
    {
        if (new MigrationOptions($options, $this->console)->isNetworkOnly()) {
            $network = $this->status->ofNetwork($options);

            $this->reports->refusals($network->status->refusals);
            $this->console->success(
                $this->list($network->status, $network->isHeldBack(...)),
            );

            return;
        }

        $gathered = $this->status->gathered($options);

        foreach ($gathered->unreachedReasons as $reason) {
            $this->console->warning($this->printer->reason($reason));
        }

        $this->reports->refusals($gathered->status->refusals);

        $summary = $this->list($gathered->status, $gathered->isHeldBack(...));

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
     * a line for each outstanding migration, told apart by whether a run
     * would apply it or leave it behind a refusal
     *
     * @param Closure(StatusEntry): bool $isHeldBack
     *
     * @return string how many there are
     */
    private function list(Status $status, Closure $isHeldBack): string
    {
        $outstanding   = $status->outstandingEntries();
        $heldBackCount = 0;

        foreach ($outstanding as $entry) {
            $verb = 'would apply';

            if ($isHeldBack($entry)) {
                $verb = 'held back';
                ++$heldBackCount;
            }

            $this->console->log(
                sprintf(
                    '%-11s  %s  %s',
                    $verb,
                    $entry->id->migrationId->label(),
                    $entry->id->target->label(),
                ),
            );
        }

        $summary = sprintf('%d migration(s) outstanding', count($outstanding));

        return 0 === $heldBackCount
            ? $summary
            : sprintf('%s, %d of them held back', $summary, $heldBackCount);
    }
}
