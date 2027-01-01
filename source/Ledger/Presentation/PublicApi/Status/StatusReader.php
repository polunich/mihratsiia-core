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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status;

use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobStarter;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\HasOutstandingMigrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntryFields;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * where the migrations of the extensions stand, for code outside the core:
 * of this process's own site, of any site of the network, of the installation
 * and the network alone, or in counts. a read records nothing and is no job.
 *
 * every call sees the network of this process alone.
 *
 * `status()` is of the site whose plugins and theme this process loaded.
 * `switch_to_blog()` loads none, so until `restore_current_blog()`
 * it throws a `LogicException`: code that goes over the sites reads each
 * by its id (`siteStatus()`)
 *
 * @api
 */
final readonly class StatusReader
{
    /**
     * the method that takes a site by its id, for the message of a call
     * made while the process is switched to another one
     */
    private const string OF_ANOTHER_SITE = 'siteStatus() reads it';

    public function __construct(
        private ReadStatus $readStatus,
        private GatherStatus $gatherStatus,
        private ReadNetworkStatus $readNetworkStatus,
        private ReadStatusSummaries $readStatusSummaries,
        private ReadNetworkOverview $readNetworkOverview,
        private ReadSiteOverview $readSiteOverview,
        private HasOutstandingMigrations $outstanding,
        private JobStarter $jobs,
    ) {}

    /**
     * where each migration stands on the installation,
     * on the network and on this site, a window at a time,
     * and how many the filter keeps, as `wp mihratsiia migration status`
     * and the migrations of a site of the REST API read them.
     * the filter is written as `Core::sites()` takes one,
     * as `['state' => ['@in' => ['pending', 'failed']]]`,
     * and the sort names the fields to sort on, each descending where it starts
     * with `-`, as `['-startTime']`; the migrations the sort leaves equal,
     * every one without a sort, stay in the order they would run
     *
     * @param list<string>|null $extensions null for every registered extension
     * @param array<string, mixed>|null $filter the migrations to read,
     *                                          every one where null
     * @param list<string> $sort the fields to sort on
     * @param int $offset how many migrations to skip
     * @param int|null $limit how many migrations to read at most,
     *                        null for every one from the offset on
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when an extension id breaks its rule
     *                                  (`ExtensionId`), the filter names
     *                                  a field or an operator the migrations do
     *                                  not open, the sort names a field
     *                                  they are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function status(
        ?array $extensions = null,
        ?array $filter = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): StatusRecord {
        $query     = self::migrationsQuery($filter, $sort, $offset, $limit);
        $siteId    = $this->jobs->servedSiteId(self::OF_ANOTHER_SITE);
        $selection = Selection::networkAndSite($siteId)
            ->withExtensions(self::extensionIds($extensions));

        return self::statusRecord(
            ($this->readStatus)($selection),
            $query,
            $siteId,
        );
    }

    /**
     * where each migration stands on the installation, on the network
     * and on a site of this network, as a process of that site reads them,
     * a window at a time, and how many the filter keeps:
     * `status()` for any site, whichever site code switched this process to.
     * a site other than this process's own is asked in a process of its own,
     * so each call takes as long as that site does to answer:
     * the counts of many sites are read by `summaries()`.
     * the extensions, the filter, the sort and the window
     * are those of `status()`
     *
     * @param list<string>|null $extensions null for every extension
     *                                      the site registers
     * @param array<string, mixed>|null $filter the migrations to read,
     *                                          every one where null
     * @param list<string> $sort the fields to sort on
     * @param int $offset how many migrations to skip
     * @param int|null $limit how many migrations to read at most,
     *                        null for every one from the offset on
     *
     * @throws InvalidArgumentException when an id breaks its rule (`SiteId`,
     *                                  `ExtensionId`), the filter names a field
     *                                  or an operator the migrations do
     *                                  not open, the sort names a field
     *                                  they are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws UnreachedException when the network has no site of the id,
     *                            or no process of the site answered
     * @throws InvalidExtensionException when an extension is registered
     *                                   wrongly on the site, or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function siteStatus(
        int $siteId,
        ?array $extensions = null,
        ?array $filter = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): StatusRecord {
        $id    = new SiteId($siteId);
        $query = self::migrationsQuery($filter, $sort, $offset, $limit);

        return self::statusRecord(
            $this->gatherStatus->ofSite($id, self::extensionIds($extensions)),
            $query,
            $id,
        );
    }

    /**
     * where each migration of the installation and of the network stands,
     * whichever site registers it, a window at a time,
     * as `wp mihratsiia migration status --network-only`
     * and the route `migrationNetworkOverview/migrations` of the REST API
     * read them. each is told once, with the site that registers it
     * (`MigrationRecord::$registeringSiteId`), and an extension is refused
     * where every site that registers it refuses it. no other site is asked:
     * what a site registers is what its last check kept.
     * the filter, the sort and the window are those of `status()`
     *
     * @param list<string>|null $extensions null for every extension
     *                                      a site registers
     * @param array<string, mixed>|null $filter the migrations to read,
     *                                          every one where null
     * @param list<string> $sort the fields to sort on
     * @param int $offset how many migrations to skip
     * @param int|null $limit how many migrations to read at most,
     *                        null for every one from the offset on
     *
     * @throws InvalidArgumentException when an extension id breaks its rule
     *                                  (`ExtensionId`), the filter names
     *                                  a field or an operator the migrations do
     *                                  not open, the sort names a field
     *                                  they are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function networkStatus(
        ?array $extensions = null,
        ?array $filter = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): StatusRecord {
        $query = self::migrationsQuery($filter, $sort, $offset, $limit);

        return StatusRecord::fromPage(
            ($this->readNetworkStatus)(self::extensionIds($extensions))
                ->page($query),
        );
    }

    /**
     * what each site found when it last checked itself,
     * by site id, of every site or of those named,
     * as the sites of a page of `Core::sites()`,
     * each with whether that check is stale as the call reads it;
     * a site never checked has none,
     * or one that tells only why no process of it could be asked
     *
     * @param list<int>|null $siteIds the sites, every one where null
     *
     * @return array<int, StatusSummaryRecord>
     *
     * @throws InvalidArgumentException when an id is below 1
     * @throws DatabaseException
     */
    public function summaries(?array $siteIds = null): array
    {
        if (null !== $siteIds) {
            $siteIds = array_map(
                static fn(int $siteId): SiteId => new SiteId($siteId),
                $siteIds,
            );
        }

        return array_map(
            StatusSummaryRecord::fromSummary(...),
            ($this->readStatusSummaries)($siteIds),
        );
    }

    /**
     * the summaries of every site counted,
     * beside the migrations of the installation and of the network in counts,
     * whichever site registers them, read by this call,
     * as `wp mihratsiia migration network-overview get`
     * and the route `migrationNetworkOverview` of the REST API read them
     *
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function networkOverview(): NetworkOverviewRecord
    {
        return NetworkOverviewRecord::fromOverview(
            ($this->readNetworkOverview)(),
        );
    }

    /**
     * the migrations of the installation, of the network and of a site
     * of this network in counts, as a process of that site reads them,
     * as `wp mihratsiia migration site-overview get`
     * and the relationship `migrationOverview` of a site of the REST API
     * read them: `siteStatus()` without the migrations themselves.
     * a site other than this process's own is asked in a process of its own,
     * so each call takes as long as that site does to answer:
     * the counts of many sites, as old as their checks,
     * are read by `summaries()`
     *
     * @throws InvalidArgumentException when the id breaks its rule (`SiteId`)
     * @throws UnreachedException when the network has no site of the id,
     *                            or no process of the site answered
     * @throws InvalidExtensionException when an extension is registered
     *                                   wrongly on the site, or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function siteOverview(int $siteId): SiteOverviewRecord
    {
        return SiteOverviewRecord::fromOverview(
            ($this->readSiteOverview)(new SiteId($siteId)),
        );
    }

    /**
     * whether a migrate run would apply a migration of the extension
     * on the installation, on the network or on the site,
     * or one of the three jumped over a migration
     * the extension removed since (`Extension::withRemovedMigrations()`)
     *
     * @throws InvalidArgumentException when an id breaks its rule
     *                                  (`ExtensionId`, `SiteId`)
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   the extension is not registered,
     *                                   a directory of it
     *                                   or its baseline cannot be read,
     *                                   its code is not installed
     *                                   where wordpress loads it from,
     *                                   or code other than the owner the ledger
     *                                   keeps for its id registers it
     * @throws InvalidMigrationFileException when a file is misnamed,
     *                                       or a name is in two directories
     *                                       of the extension
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     * @throws DatabaseException
     */
    public function hasOutstanding(string $extension, int $siteId): bool
    {
        return ($this->outstanding)(
            new ExtensionId($extension),
            new SiteId($siteId),
        );
    }

    /**
     * the window of the status as the process of the site read it
     */
    private static function statusRecord(
        Status $status,
        Query $query,
        SiteId $siteId,
    ): StatusRecord {
        return StatusRecord::fromPage(
            $status->page($query, RegisteredMigration::by($siteId)),
        );
    }

    /**
     * @param array<string, mixed>|null $filter
     * @param list<string> $sort
     *
     * @throws InvalidArgumentException
     */
    private static function migrationsQuery(
        ?array $filter,
        array $sort,
        int $offset,
        ?int $limit,
    ): Query {
        $parser = QueryParser::forArguments(
            StatusEntryFields::all(),
            'migrations',
        );

        return new Query(
            null === $filter ? null : $parser->filter($filter),
            $parser->orders($sort),
            new Window($offset, $limit),
            isTotalCountRequested: true,
        );
    }

    /**
     * @param list<string>|null $ids
     *
     * @return list<ExtensionId>|null
     *
     * @throws InvalidArgumentException when an id breaks its rule
     */
    private static function extensionIds(?array $ids): ?array
    {
        return null === $ids ? null : ExtensionId::fromValues($ids);
    }
}
