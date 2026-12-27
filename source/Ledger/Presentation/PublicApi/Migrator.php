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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use Closure;
use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Start;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\LockHeldStoppage;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecord;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecords;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\PlanNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PlanNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\HasOutstandingMigrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntryFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * the runs on the migrations of the extensions, for code outside the core.
 * each run is a job, so the history and the screen show it as asked from PHP
 * by the current user; reading the status records nothing.
 *
 * - `check()`, `migrate()`, `repair()`, `rollBack()`, `handOver()`
 *   and `forget()` work on the installation, on the network
 *   and on this process's own site, with the extensions registered
 *   in this process: each performs its job at once, within the limits
 *   of this process, and hands back what it did
 * - `startCheck()`, `startMigrateRun()` and `startRepair()` start a job of
 *   any sites and hand it back at once, with none of them served:
 *   `JobControl` performs it, in this process or in any other.
 *   each site is served by a process that loads the code of that site
 * - `startNetworkMigrateRun()` and `startNetworkRepair()` start one
 *   of the installation and the network alone in the same way, over the sites
 *   the core chooses: those that register what is to be done there
 *   (`networkStatus()`)
 *
 * every call sees the network of this process alone: its sites, its jobs
 * and its runs.
 *
 * `status()` and the calls that perform their job at once are of the site
 * whose plugins and theme this process loaded. `switch_to_blog()` loads none,
 * so until `restore_current_blog()` they throw a `LogicException`,
 * all but `forget()`, which is of every site. code that goes over the sites
 * reads each by its id (`siteStatus()`) and starts a job of them
 * (`startMigrateRun()`, `JobControl::perform()`)
 *
 * @api
 */
final readonly class Migrator
{
    /**
     * @param Fields $siteFields the fields a filter of the sites names
     * @param Closure(): Limits $processLimits the limits of this process,
     *                                         which every call is narrowed to
     */
    public function __construct(
        private ReadStatus $readStatus,
        private GatherStatus $gatherStatus,
        private ReadSiteOverview $readSiteOverview,
        private ReadNetworkOverview $readNetworkOverview,
        private ReadNetworkStatus $readNetworkStatus,
        private PlanNetworkMigrateRun $planNetworkMigrateRun,
        private PlanNetworkRepair $planNetworkRepair,
        private Start $startJob,
        private StartAndPerform $startAndPerformJob,
        private Reader $jobReader,
        private JobRecords $jobRecords,
        private HasOutstandingMigrations $outstanding,
        private ReadStatusSummaries $readStatusSummaries,
        private RunReader $runReader,
        private InstalledCode $installedCode,
        private Sites $sites,
        private Fields $siteFields,
        private Closure $processLimits,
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
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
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
        $siteId    = $this->siteId();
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
     * a window at a time, and how many the filter keeps: `status()`
     * for any site, whichever site code switched this process to.
     * a site other than this process's own is asked in a process of its own,
     * so each call takes as long as that site does to answer:
     * the counts of many sites are read by `statusSummaries()`.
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
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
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
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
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
     * checks this site: reads each migration of the site, those above it left
     * out, and keeps the counts the summaries of the sites list
     * (`statusSummaries()`), as a check job of the REST API and WP-CLI does.
     * a check holds no lock and writes nothing to the ledger
     *
     * @return StatusSummaryRecord what the check found and kept
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws LockHeldException never: a check holds no lock
     * @throws SiteNotServedException
     * @throws ParametersTooLargeException never: a check names one site
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
     *                                 other than an `InvalidExtensionException`
     */
    public function check(): StatusSummaryRecord
    {
        return StatusSummaryRecord::fromCheck($this->startAndPerform(
            new CheckParameters($this->site()),
            StatusSummary::class,
        ));
    }

    /**
     * applies what is outstanding on the installation, on the network
     * and on this site, in that order. a migrate run that reaches the time
     * limit, its own or the one of this process,
     * starts no further migration, and its job calls the site no second time:
     * the report is not complete, and the next migrate run goes on
     *
     * @param list<string>|null $extensions null for every registered extension
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when an extension id breaks
     *                                  its rule (`ExtensionId`)
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws SiteNotServedException
     * @throws ParametersTooLargeException when the extensions named take more
     *                                     than a job keeps
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 or of the migrate run's events threw,
     *                                 which ended it
     */
    public function migrate(
        ?array $extensions = null,
        Limits $limits = new Limits(),
    ): MigrateReport {
        return $this->startAndPerform(
            new MigrateParameters(
                $this->site(),
                self::extensionIds($extensions),
                $limits,
                callsSitesAgain: false,
            ),
            MigrateReport::class,
        );
    }

    /**
     * undoes one migrate run: its versioned migrations, the newest first.
     * one that cannot be undone refuses the whole rollback,
     * which then undoes none and tells why in the refusals of its report
     *
     * @param int|null $runId null for the latest migrate run that applied
     *                        a versioned migration of a registered extension
     * @param int $lockWaitSeconds how long to wait
     *                             for another process to let go of the lock
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when the id breaks its rule (`RunId`),
     *                                  or the wait is negative
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws SiteNotServedException
     * @throws ParametersTooLargeException never: a rollback names no extensions
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 or of the rollback's events threw,
     *                                 which ended it
     */
    public function rollBack(
        ?int $runId = null,
        int $lockWaitSeconds = 0,
    ): RollBackReport {
        return $this->startAndPerform(
            new RollBackParameters(
                $this->site(),
                null === $runId ? null : new RunId($runId),
                new Limits($lockWaitSeconds),
            ),
            RollBackReport::class,
        );
    }

    /**
     * makes the ledger agree with the migration files, running no migration:
     * the checksum of an applied versioned migration whose file was edited
     * is realigned, an applied migration whose file is gone is marked deleted,
     * and the rows of sites and networks that no longer exist are forgotten,
     * whichever extensions are named
     *
     * @param list<string>|null $extensions null for every registered extension
     * @param string|null $migration one migration's name,
     *                               null for every migration of the extensions
     * @param int $lockWaitSeconds how long to wait
     *                             for another process to let go of the lock
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when an extension id
     *                                  or the name breaks its rule
     *                                  (`ExtensionId`, `MigrationName`),
     *                                  or the wait is negative
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws SiteNotServedException
     * @throws ParametersTooLargeException when the extensions named take more
     *                                     than a job keeps
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 or of the repair's events threw,
     *                                 which ended it
     */
    public function repair(
        ?array $extensions = null,
        ?string $migration = null,
        int $lockWaitSeconds = 0,
    ): RepairReport {
        return $this->startAndPerform(
            new RepairParameters(
                $this->site(),
                self::extensionIds($extensions),
                null === $migration ? null : new MigrationName($migration),
                new Limits($lockWaitSeconds),
            ),
            RepairReport::class,
        );
    }

    /**
     * starts a check of the sites the filter keeps, as a client of the REST
     * API does: each reads its migrations and keeps the counts the summaries
     * of the sites list (`statusSummaries()`)
     *
     * @param array<string, mixed>|null $siteFilter the sites, written
     *                                              as `Core::sites()` takes
     *                                              them; null for every site
     *                                              that is not blocked
     *                                              (`SiteRecord::$isBlocked`)
     *
     * @return JobRecord the job, started and not performed (`JobControl`)
     *
     * @throws InvalidArgumentException when the filter names a field
     *                                  or an operator the sites do not open
     * @throws ParametersTooLargeException when the filter takes more
     *                                     than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function startCheck(?array $siteFilter): JobRecord
    {
        return $this->start(
            new CheckParameters($this->sitesOf($siteFilter)),
        );
    }

    /**
     * starts a migrate run on the sites the filter keeps, as a client
     * of the REST API does: each applies what is outstanding
     * on the installation, on the network and on itself.
     * a site whose migrate run reached its time limit is called
     * again by a later step of the job, until nothing is left on it
     *
     * @param array<string, mixed>|null $siteFilter the sites, written
     *                                              as `Core::sites()` takes
     *                                              them; null for every site
     *                                              that is not blocked
     *                                              (`SiteRecord::$isBlocked`)
     * @param list<string>|null $extensions null for every extension
     *                                      each site registers
     * @param Limits $limits those of each call of a site, held within the ones
     *                       of the process that performs the job
     *
     * @return JobRecord the job, started and not performed (`JobControl`)
     *
     * @throws InvalidArgumentException when the filter names a field
     *                                  or an operator the sites do not open,
     *                                  or an extension
     *                                  id breaks its rule (`ExtensionId`)
     * @throws ParametersTooLargeException when the filter and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function startMigrateRun(
        ?array $siteFilter,
        ?array $extensions = null,
        Limits $limits = new Limits(),
    ): JobRecord {
        return $this->start(
            new MigrateParameters(
                $this->sitesOf($siteFilter),
                self::extensionIds($extensions),
                $limits,
            ),
        );
    }

    /**
     * starts a repair of the sites the filter keeps, as a client
     * of the REST API does: on each the ledger is made to agree
     * with the migration files, as `repair()` does on this site
     *
     * @param array<string, mixed>|null $siteFilter the sites, written
     *                                              as `Core::sites()` takes
     *                                              them; null for every site
     *                                              that is not blocked
     *                                              (`SiteRecord::$isBlocked`)
     * @param list<string>|null $extensions null for every extension
     *                                      each site registers
     * @param string|null $migration one migration's name,
     *                               null for every migration of the extensions
     * @param int $lockWaitSeconds how long each call of a site waits
     *                             for another process to let go of the lock,
     *                             held within the wait of the process
     *                             that performs the job
     *
     * @return JobRecord the job, started and not performed (`JobControl`)
     *
     * @throws InvalidArgumentException when the filter names a field
     *                                  or an operator the sites do not open,
     *                                  an extension id
     *                                  or the name breaks its rule
     *                                  (`ExtensionId`, `MigrationName`),
     *                                  or the wait is negative
     * @throws ParametersTooLargeException when the filter and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function startRepair(
        ?array $siteFilter,
        ?array $extensions = null,
        ?string $migration = null,
        int $lockWaitSeconds = 0,
    ): JobRecord {
        return $this->start(
            new RepairParameters(
                $this->sitesOf($siteFilter),
                self::extensionIds($extensions),
                null === $migration ? null : new MigrationName($migration),
                new Limits($lockWaitSeconds),
            ),
        );
    }

    /**
     * starts a migrate run of the installation and the network alone,
     * as a client of the REST API
     * and `wp mihratsiia migration migrate --network-only` do.
     * the core chooses the sites: each extension with a migration outstanding
     * on either is run on the lowest site that registers it
     * and does not refuse it, one no process of which answered last,
     * and the job tells the sites in its filter.
     * the migrations of the sites stay as they are
     *
     * @param list<string>|null $extensions null for every extension
     *                                      a site registers
     * @param Limits $limits those of each call of a site, held within the ones
     *                       of the process that performs the job
     *
     * @return JobRecord the job, started and not performed (`JobControl`);
     *                   of no site where nothing is outstanding
     *
     * @throws InvalidArgumentException when an extension
     *                                  id breaks its rule (`ExtensionId`)
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws ParametersTooLargeException when the sites and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
     *                                 other than an `InvalidExtensionException`
     */
    public function startNetworkMigrateRun(
        ?array $extensions = null,
        Limits $limits = new Limits(),
    ): JobRecord {
        return $this->start(
            ($this->planNetworkMigrateRun)(
                self::extensionIds($extensions),
                $limits,
            ),
        );
    }

    /**
     * starts a repair of the installation and the network alone,
     * as a client of the REST API
     * and `wp mihratsiia migration repair --network-only` do. the core
     * chooses the sites: each extension with an applied migration
     * of either whose file changed or is gone is repaired on the lowest
     * site that registers it, and the job tells the sites in its filter
     *
     * @param list<string>|null $extensions null for every extension
     *                                      a site registers
     * @param string|null $migration one migration's name,
     *                               null for every migration of the extensions
     * @param int $lockWaitSeconds how long each call of a site waits
     *                             for another process to let go of the lock,
     *                             held within the wait of the process
     *                             that performs the job
     *
     * @return JobRecord the job, started and not performed (`JobControl`);
     *                   of no site where nothing is to be repaired
     *
     * @throws InvalidArgumentException when an extension id
     *                                  or the name breaks its rule
     *                                  (`ExtensionId`, `MigrationName`),
     *                                  or the wait is negative
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws ParametersTooLargeException when the sites and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
     *                                 other than an `InvalidExtensionException`
     */
    public function startNetworkRepair(
        ?array $extensions = null,
        ?string $migration = null,
        int $lockWaitSeconds = 0,
    ): JobRecord {
        return $this->start(
            ($this->planNetworkRepair)(
                self::extensionIds($extensions),
                null === $migration ? null : new MigrationName($migration),
                new Limits($lockWaitSeconds),
            ),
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
    public function statusSummaries(?array $siteIds = null): array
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
     * what the runs of each job named came to, summed over its sites,
     * by job id, as the REST API and WP-CLI tell it beside the job;
     * a job none of whose runs ran, a check among them, has none
     *
     * @param list<int> $jobIds
     *
     * @return array<int, RunCounts>
     *
     * @throws InvalidArgumentException when an id breaks its rule: 1 or more
     * @throws DatabaseException
     */
    public function jobCounts(array $jobIds): array
    {
        return $this->runReader->countsOfJobs(
            array_map(static fn(int $id): JobId => new JobId($id), $jobIds),
        );
    }

    /**
     * what the runs of a job came to on each site named, by site id;
     * a site none of them ran on has none
     *
     * @param list<int> $siteIds
     *
     * @return array<int, RunCounts>
     *
     * @throws InvalidArgumentException when an id breaks its rule
     *                                  (`SiteId`): 1 or more
     * @throws DatabaseException
     */
    public function jobSiteCounts(int $jobId, array $siteIds): array
    {
        $job = new JobId($jobId);

        return $this->runReader->countsOfJobSites(
            array_map(
                static fn(int $siteId): array => [$job, new SiteId($siteId)],
                $siteIds,
            ),
        )[$jobId] ?? [];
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
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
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
     * are read by `statusSummaries()`
     *
     * @throws InvalidArgumentException when the id breaks its rule (`SiteId`)
     * @throws UnreachedException when the network has no site of the id,
     *                            or no process of the site answered
     * @throws InvalidExtensionException when an extension is registered
     *                                   wrongly on the site, or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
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
     * on the installation, on the network or on the site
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
     *                                 of `mihratsiia_migration_register` threw
     *                                 anything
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
     * hands an extension id over to the code that registers it on this site,
     * as `wp mihratsiia migration hand-over` does.
     * the ledger keeps one owner to each extension id for the installation:
     * the plugin, must-use plugin or theme whose code first wrote its rows.
     * code that registers the id from another directory is refused
     * while that owner is installed, and while it is gone,
     * until a hand-over names the code active on this site its owner:
     * the rows the owner applied become its own.
     * call it only once that code is known to be the same product, moved.
     * an id with no owner kept gets that code as its owner;
     * an id that already belongs to it is left as it is.
     * a refused hand-over changes nothing
     * and tells why in the refusals of its report
     *
     * @param int $lockWaitSeconds how long to wait
     *                             for another process to let go of the lock
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when the extension id breaks its rule
     *                                  (`ExtensionId`), or the wait is negative
     * @throws InvalidExtensionException when an extension is registered wrongly
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws SiteNotServedException
     * @throws ParametersTooLargeException never:
     *                                     a hand-over names one extension
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 or of the hand-over's events threw,
     *                                 which ended it
     */
    public function handOver(
        string $extension,
        int $lockWaitSeconds = 0,
    ): HandOverReport {
        return $this->startAndPerform(
            new HandOverParameters(
                $this->siteId(),
                new ExtensionId($extension),
                new Limits($lockWaitSeconds),
            ),
            HandOverReport::class,
        );
    }

    /**
     * forgets what the ledger keeps of an extension id as its plugin leaves:
     * the rows of each of its migrations on the installation,
     * on every network and on every site, then its owner:
     * the files of the plugin leave all of them at once.
     * a migration of the id runs again wherever code registers it later.
     * the tables and the data the migrations wrote stay as they are:
     * the plugin drops them itself.
     * it is meant for the uninstall of the plugin (`register_uninstall_hook()`,
     * `uninstall.php`), which may find the plugin still installed
     * and its code still loaded; it is refused
     * while code of another plugin or theme on this site registers the id,
     * or the owner the ledger keeps is installed and is another
     *
     * @param string $pluginFile the main file of the plugin that leaves,
     *                           as `__FILE__` there names it
     * @param int $lockWaitSeconds how long to wait
     *                             for another process to let go of the lock
     *
     * @throws InvalidArgumentException when the extension id breaks its rule
     *                                  (`ExtensionId`), or the wait is negative
     * @throws InvalidExtensionException when the plugin
     *                                   file names no plugin installed,
     *                                   or an extension is registered wrongly
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws SiteNotServedException
     * @throws ParametersTooLargeException never: a forget names one extension
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 or of the forget's events threw,
     *                                 which ended it
     */
    public function forget(
        string $extension,
        string $pluginFile,
        int $lockWaitSeconds = 0,
    ): ForgetReport {
        $extensionId = new ExtensionId($extension);

        return $this->startAndPerform(
            new ForgetParameters(
                $this->sites->ownId(),
                $extensionId,
                $this->installedCode->owner(
                    $extensionId,
                    OwnerKind::Plugin,
                    $pluginFile,
                ),
                new Limits($lockWaitSeconds),
            ),
            ForgetReport::class,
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
     * @param Parameters<object> $parameters
     *
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function start(Parameters $parameters): JobRecord
    {
        return $this->jobRecords->ofJob(
            $this->jobReader->view(
                ($this->startJob)($parameters, $this->origin()),
            ),
        );
    }

    /**
     * @param array<string, mixed>|null $filter
     *
     * @throws InvalidArgumentException when it names a field or an operator
     *                                  the sites do not open
     */
    private function sitesOf(?array $filter): ?Filter
    {
        if (null === $filter) {
            return null;
        }

        return QueryParser::forArguments($this->siteFields, 'sites')
            ->filter($filter);
    }

    /**
     * starts the job, performs it here and hands back what the site's process
     * answered; the job's parameters name this process's own site,
     * which it serves itself
     *
     * @template A of Report|StatusSummary
     *
     * @param Parameters<A> $parameters
     * @param class-string<A> $answerClass what the site's process answers a job
     *                                     of the kind
     *
     * @return A
     *
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws LockHeldException when another process held the lock,
     *                           which stopped the job
     * @throws SiteNotServedException when the job ended
     *                                without the site's answer otherwise
     * @throws ParametersTooLargeException when what the job covers takes more
     *                                     than a job keeps
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener of the core's actions
     *                                 threw, which stopped the job
     */
    private function startAndPerform(
        Parameters $parameters,
        string $answerClass,
    ): Report|StatusSummary {
        $served = null;

        try {
            $job = ($this->startAndPerformJob)(
                $parameters,
                $this->origin(),
                ($this->processLimits)(),
                static function (Step $step) use (&$served): void {
                    $served = self::lastServed($step, $served);
                },
            );
        } catch (
            InvalidExtensionException
            |ParametersTooLargeException $exception
        ) {
            throw $exception;
        } catch (Explained $exception) {
            // the work of the ledger's kinds explains no failure
            // but an extension registered wrongly
            throw new LogicException(
                sprintf(
                    'a job of the facade failed with a failure the ledger does not explain: %s',
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }

        if ($served?->answer instanceof $answerClass) {
            return $served->answer;
        }

        if ($job->stoppage instanceof LockHeldStoppage) {
            $reason = $job->stoppage->reason;

            throw new LockHeldException(
                $reason,
                sprintf(
                    'job %d stopped at a lock another process holds: %s',
                    $job->id->value,
                    $reason->summary(),
                ),
            );
        }

        throw SiteNotServedException::inJob(
            $job,
            $this->sites->ownId(),
            $served?->reason,
        );
    }

    /**
     * the last step that served a site: the step where it served one,
     * otherwise the one kept before it
     */
    private static function lastServed(Step $step, ?Step $served): ?Step
    {
        if (null === $step->siteId) {
            return $served;
        }

        return $step;
    }

    private function site(): Filter
    {
        return SiteFields::withId($this->siteId());
    }

    /**
     * the site of a call that is of the site of this process alone.
     * a call made for the site code switched to would leave out
     * what that site registers and this process did not load,
     * and tell nothing of it
     *
     * @throws LogicException while code keeps the process switched
     *                        to another site
     */
    private function siteId(): SiteId
    {
        $ownId      = $this->sites->ownId();
        $switchedId = $this->sites->switchedId();

        if (null !== $switchedId) {
            throw new LogicException(
                sprintf(
                    'this process serves site %1$d and is switched to site %2$d, whose plugins and theme it did not load; call restore_current_blog() first, or name site %2$d in the call: siteStatus() reads it, startMigrateRun() starts a job of it',
                    $ownId->value,
                    $switchedId->value,
                ),
            );
        }

        return $ownId;
    }

    private function origin(): Origin
    {
        return new Origin(EntryPoint::Php, get_current_user_id());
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
        if (null === $ids) {
            return null;
        }

        return array_map(
            static fn(string $id): ExtensionId => new ExtensionId($id),
            $ids,
        );
    }
}
