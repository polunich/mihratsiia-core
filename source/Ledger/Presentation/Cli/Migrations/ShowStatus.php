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
use DateTimeInterface;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\GatheredStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\NetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusPage;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;

/**
 * `wp mihratsiia migration status`
 */
final readonly class ShowStatus
{
    private const array FIELDS = [
        'extension_id',
        'migration_name',
        'target',
        'state',
        'is_outstanding',
        'is_automatic',
        'checksum',
        'run_id',
        'start_time',
        'finish_time',
        'duration_milliseconds',
        'error',
        'validation_error',
        'early_dependents',
        'registering_site_id',
    ];

    /**
     * @param Closure(): GatherStatus $gatherStatus
     * @param Closure(): ReadNetworkStatus $readNetworkStatus
     * @param Closure(): Sites $sites
     * @param Closure(): SiteDirectory $siteDirectory
     */
    public function __construct(
        private Closure $gatherStatus,
        private Closure $readNetworkStatus,
        private Closure $sites,
        private Closure $siteDirectory,
        private SiteFilterOption $siteFilterOption,
        private ExtensionOption $extensionOption,
        private QueryOptions $queryOptions,
        private Console $console,
        private Printer $printer,
        private ReportPrinter $reports,
    ) {}

    /**
     * shows where every migration stands, keeping nothing
     *
     * a site whose process could not be read is told and left out of the list,
     * and so is an extension that is refused: one that cannot be read,
     * is not installed where WordPress loads it from,
     * or has an id the ledger keeps for other code
     *
     * `--network-only` lists every migration of the installation
     * and of the network, whichever site registers its plugin or theme,
     * and asks no other site: what a site registers is what its last check kept
     *
     * `--filter` and `--sort` read a query as the migrations of a site
     * in the REST API do. a filter is JSON: fields with their operators,
     * as `{"state": {"@in": ["pending", "failed"]}}`,
     * `{"extensionId": {"@eq": "shop"}}`
     * or `{"isOutstanding": {"@eq": true}}`, a yes or no as JSON writes one;
     * `@and` and `@or` over a list of such objects, `@not` over one.
     * a sort names fields, comma-separated, each descending where it starts
     * with `-`, as `-startTime`; the migrations it leaves equal, every one
     * without a sort, stay in the order they would run
     *
     * ## OPTIONS
     *
     * [--extension=<ids>]
     * : comma-separated extension ids. default: every one the site registers
     *
     * [--all-sites]
     * : also ask a process of each other site that is not blocked
     *
     * [--site-filter=<filter>]
     * : the sites to ask, as `site list --filter` takes them
     *
     * [--network-only]
     * : list the migrations of the installation and of the network alone
     *
     * [--filter=<filter>]
     * : the migrations to list, as JSON
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated
     *
     * [--offset=<offset>]
     * : how many migrations to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many migrations to list at most, all of them where it is not given
     *
     * [--field=<field>]
     * : the one field to print, its value alone for each row
     *
     * [--fields=<fields>]
     * : the fields to print, comma-separated; every field where not given
     *
     * [--format=<format>]
     * : render output in a particular format
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     *   - count
     * ---
     *
     * ## AVAILABLE FIELDS
     *
     * each row is one migration on one target, with these fields:
     *
     * * extension_id: the plugin or theme the migration belongs to
     * * migration_name: the file name of the migration without `.php`
     * * target: `installation`, `network <id>` or `site <id>`,
     *   what the migration applies to
     * * state: where the migration stands on the target;
     *   `skipped` where its condition does not hold there
     * * is_outstanding: `yes` where a migrate run would apply the migration:
     *   its file is on disk, and it is not applied, as one marked deleted
     *   whose file is back, or is repeatable and changed since,
     *   and its condition holds; `no` otherwise
     * * is_automatic: `yes` where a site applies the migration
     *   with no operator asking for it: its extension switched that on,
     *   the operator left it on, and the extension does not declare
     *   the migration manual; `no` otherwise
     * * checksum: whether an applied migration still matches its file;
     *   empty while no row froze the checksum, and for an outdated repeatable
     *   migration, which `state` tells
     * * run_id: the run of the last attempt at the migration on the target,
     *   a migrate run or a rollback that failed; empty for a baseline
     *   and where no row is kept
     * * start_time: when the last attempt at the migration began
     *   on the target, or when a baseline recorded it,
     *   as `2026-01-31T12:00:00+00:00`; empty where no row is kept
     * * finish_time: when the migration last finished on the target, applied,
     *   paused or failed, or when a baseline recorded it,
     *   as `2026-01-31T12:00:00+00:00`;
     *   empty while an attempt at applying it runs, and where no row is kept
     * * duration_milliseconds: how long the last attempt ran,
     *   in milliseconds; 0 while it runs and for a baseline,
     *   empty where no row is kept
     * * error: why the last attempt failed; empty where it did not fail
     * * validation_error: why a migrate run refuses the extension over
     *   the migration and what a repair does about it; empty where the file
     *   of an applied migration is there and unchanged
     * * early_dependents: the migrations of other extensions
     *   that were asked to wait for this one and were applied before it,
     *   on its target or below it, comma-separated,
     *   each as `<extension id>/<migration name>`; empty where there is none
     * * registering_site_id: the site whose code registers the extension
     *   as the row tells it: the site whose process read the row,
     *   and with `--network-only` the lowest that registers it
     *   and does not refuse it; a site that is blocked or did not answer
     *   the last time is taken only where there is no other
     *
     * ## EXIT STATUS
     *
     * * 0: the status of every site the options select was read;
     *   a warning tells each extension and each migration that is refused
     * * 1: the status of a site could not be read, and the rows leave it out,
     *   `--site-filter` is no filter of the sites or comes
     *   with `--all-sites`, `--network-only` comes with either,
     *   `--filter` is no JSON or names a field
     *   or an operator the migrations do not open, `--sort` names a field
     *   the migrations are not sorted on, `--offset` or `--number`
     *   is no whole number, `--field` or `--fields` names a field the rows
     *   do not have, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration status
     *     wp mihratsiia migration status --all-sites --format=json
     *     wp mihratsiia migration status --network-only
     *     wp mihratsiia migration status --filter='{"state":{"@eq":"failed"}}'
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $query   = new Query(
            $this->queryOptions->filter($options->text('filter')),
            $this->queryOptions->orders($options->text('sort')),
            $options->window(),
        );

        if (new MigrationOptions($options, $this->console)->isNetworkOnly()) {
            $this->print($options, $this->ofNetwork($options)->page($query));

            return;
        }

        $gathered  = $this->gathered($options);
        $addresses = $this->addresses(array_map(
            static fn(int $siteId): SiteId => new SiteId($siteId),
            array_keys($gathered->unreachedReasons),
        ));

        foreach ($gathered->unreachedReasons as $siteId => $reason) {
            $this->console->warning(
                sprintf(
                    'the status of site %s could not be read: %s',
                    $addresses[$siteId],
                    $this->printer->reason($reason),
                ),
            );
        }

        $this->print($options, $gathered->page($query));

        if ([] !== $gathered->unreachedReasons) {
            $this->console->fail(
                sprintf(
                    'the status of %d site(s) could not be read',
                    count($gathered->unreachedReasons),
                ),
            );
        }
    }

    /**
     * the refusals, then a row for each migration
     */
    private function print(Options $options, StatusPage $page): void
    {
        $migrations = $page->migrations->items;

        $this->reports->refusals($page->refusals);

        // the reasons in words, which a row of a migration cannot word itself

        $this->console->items(
            $options->output(),
            array_map($this->row(...), $migrations),
            self::FIELDS,
        );
    }

    /**
     * where the migrations of the installation and of the network stand,
     * whichever site registers them, of the extensions the options name;
     * a failure ends the command as that of `gathered()` does
     */
    public function ofNetwork(Options $options): NetworkStatus
    {
        try {
            return ($this->readNetworkStatus)()(
                $this->extensionOption->extensionIds($options),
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
     * where the migrations of what the options select stand;
     * an extension registered wrongly, a failed listener of the registration
     * or a failure of the tables ends the command
     */
    public function gathered(Options $options): GatheredStatus
    {
        try {
            return ($this->gatherStatus)()(
                $this->selection($options)->withExtensions(
                    $this->extensionOption->extensionIds($options),
                ),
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
     * the installation, the network and the sites the options name,
     * as a job covers them
     * (`SiteFilterOption::sites()`), with every extension
     *
     * @throws DatabaseException
     */
    private function selection(Options $options): Selection
    {
        $filter = $this->siteFilterOption->sites(
            $options,
            ($this->sites)()->servedId(),
        );

        if (null === $filter) {
            return Selection::everything();
        }

        $sites = ($this->siteDirectory)()->find(new Query($filter))->items;

        return Selection::network()->withSites(
            ...array_map(static fn(Site $site): SiteId => $site->id, $sites),
        );
    }

    /**
     * the reason in words, null for none
     */
    private function worded(?Reason $reason): ?string
    {
        return null === $reason ? null : $this->printer->reason($reason);
    }

    /**
     * the address of each site by its id,
     * a failure of the tables ending the command
     *
     * @param list<SiteId> $siteIds
     *
     * @return array<int, string>
     */
    private function addresses(array $siteIds): array
    {
        try {
            return $this->printer->addresses($siteIds);
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    /**
     * @return array{
     *     extension_id: string,
     *     migration_name: string,
     *     target: string,
     *     state: value-of<State>,
     *     is_outstanding: 'yes'|'no',
     *     is_automatic: 'yes'|'no',
     *     checksum: value-of<ChecksumState>|'',
     *     run_id: int|null,
     *     start_time: string|null,
     *     finish_time: string|null,
     *     duration_milliseconds: int|null,
     *     error: string|null,
     *     validation_error: string|null,
     *     early_dependents: string,
     *     registering_site_id: int,
     * }
     */
    private function row(RegisteredMigration $migration): array
    {
        $entry = $migration->entry;

        return [
            'extension_id'   => $entry->id->migrationId->extensionId->value,
            'migration_name' => $entry->id->migrationId->migrationName->value,
            'target'         => $entry->id->target->label(),
            'state'          => $entry->state()->value,
            // words, as a table prints false as an empty cell
            'is_outstanding' => $entry->isOutstanding() ? 'yes' : 'no',
            'is_automatic'   => $entry->isAutomatic ? 'yes' : 'no',
            'checksum'       => ChecksumState::of($entry)->value ?? '',
            'run_id'         => $entry->runId?->value,
            'start_time'     => $entry->startTime?->format(
                DateTimeInterface::ATOM,
            ),
            'finish_time' => $entry->finishTime?->format(
                DateTimeInterface::ATOM,
            ),
            'duration_milliseconds' => $entry->durationMilliseconds,
            'error'                 => $this->worded($entry->error),
            'validation_error'      => $this->worded($entry->validationError()),
            'early_dependents'      => implode(', ', array_map(
                static fn(MigrationId $dependent): string
                    => $dependent->label(),
                $entry->earlyDependents,
            )),
            'registering_site_id' => $migration->registeringSiteId->value,
        ];
    }
}
