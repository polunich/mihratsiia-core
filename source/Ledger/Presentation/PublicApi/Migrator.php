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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecord;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobStarter;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareRepair;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusSummaryRecord;
use Polunich\Mihratsiia\Core\Migration\Application\CreateMigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\CreatedMigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\NameWords;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * the runs on the migrations of the extensions, for code outside the core.
 * each run is a job, so the history shows it as asked from PHP
 * by the current user. `StatusReader` tells where the migrations stand,
 * and `RollbackControl` undoes what a run applied.
 *
 * - `check()`, `migrate()`, `repair()`, `handOver()` and `forget()` work
 *   on the installation, on the network and on this process's own site,
 *   with the extensions registered in this process: each performs its job
 *   at once, within the limits of this process, and hands back what it did
 * - `startCheck()`, `startMigrateRun()` and `startRepair()` start a job of
 *   any sites and hand it back at once, with none of them served:
 *   `JobControl` performs it, in this process or in any other.
 *   each site is served by a process that loads the code of that site
 * - `startNetworkMigrateRun()` and `startNetworkRepair()` start one
 *   of the installation and the network alone in the same way, over the sites
 *   the core chooses: those that register what is to be done there
 *   (`StatusReader::networkStatus()`)
 * - `createMigration()` writes the file of a new migration
 *   of an extension registered in this process, and is no job
 *
 * every call sees the network of this process alone.
 *
 * a start of a job answers at once and asks no site:
 * an extension named that the last check of none of its sites found is refused.
 * where a deploy brought the extension since, perform a job of `startCheck()`
 * before the start, as WP-CLI does by itself.
 *
 * the calls that perform their job at once are of the site whose plugins
 * and theme this process loaded. `switch_to_blog()` loads none,
 * so until `restore_current_blog()` they throw a `LogicException`,
 * all but `forget()`, which is of every site: code that goes over the sites
 * starts a job of them (`startMigrateRun()`, `JobControl::perform()`)
 *
 * @api
 */
final readonly class Migrator
{
    /**
     * the methods that start a job of another site,
     * for the message of a call made while the process is switched to it
     */
    private const string OF_ANOTHER_SITE
        = 'startCheck(), startMigrateRun() and startRepair() start a job of it';

    public function __construct(
        private PrepareMigrateRun $prepareMigrateRun,
        private PrepareNetworkMigrateRun $prepareNetworkMigrateRun,
        private PrepareRepair $prepareRepair,
        private PrepareNetworkRepair $prepareNetworkRepair,
        private CreateMigrationFile $createMigrationFile,
        private InstalledCode $installedCode,
        private Sites $sites,
        private JobStarter $jobs,
        private ExtensionJobStarter $extensionJobs,
    ) {}

    /**
     * checks this site: reads each migration of the site,
     * those above it left out, and keeps the counts that
     * the summaries of the sites list (`StatusReader::summaries()`),
     * as a check job of the REST API and WP-CLI does.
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
        return StatusSummaryRecord::fromCheck($this->extensionJobs->startAndPerform(
            new CheckParameters($this->site()),
            StatusSummary::class,
        )->answer);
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
     * @throws InvalidExtensionException when an extension named does not run
     *                                   on this site;
     *                                   when an extension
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
        return $this->extensionJobs->startAndPerform(
            ($this->prepareMigrateRun)(
                $this->site(),
                self::extensionIds($extensions),
                $limits,
                callsSitesAgain: false,
            ),
            MigrateReport::class,
        )->answer;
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
     * @throws InvalidExtensionException when an extension named
     *                                   is not registered on this site;
     *                                   when an extension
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
        return $this->extensionJobs->startAndPerform(
            ($this->prepareRepair)(
                $this->site(),
                self::extensionIds($extensions),
                null === $migration ? null : new MigrationName($migration),
                new Limits($lockWaitSeconds),
            ),
            RepairReport::class,
        )->answer;
    }

    /**
     * starts a check of the sites the filter keeps, as a client of the REST
     * API does: each reads its migrations and keeps the counts the summaries
     * of the sites list (`StatusReader::summaries()`)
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
        return $this->jobs->start(
            new CheckParameters($this->jobs->sitesOf($siteFilter)),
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
     * @throws InvalidExtensionException when an extension named runs on none
     *                                   of the sites, as their last checks
     *                                   tell (`startCheck()`);
     *                                   when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws ParametersTooLargeException when the filter and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function startMigrateRun(
        ?array $siteFilter,
        ?array $extensions = null,
        Limits $limits = new Limits(),
    ): JobRecord {
        return $this->jobs->start(
            ($this->prepareMigrateRun)(
                $this->jobs->sitesOf($siteFilter),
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
     * @throws InvalidExtensionException when an extension named is registered
     *                                   on none of the sites, as their last
     *                                   checks tell (`startCheck()`);
     *                                   when an extension
     *                                   is registered wrongly,
     *                                   or extensions run
     *                                   after each other in a cycle
     * @throws ParametersTooLargeException when the filter and the extensions
     *                                     take more than a job keeps
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function startRepair(
        ?array $siteFilter,
        ?array $extensions = null,
        ?string $migration = null,
        int $lockWaitSeconds = 0,
    ): JobRecord {
        return $this->jobs->start(
            ($this->prepareRepair)(
                $this->jobs->sitesOf($siteFilter),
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
     * the core chooses the sites: each extension with a migration on either
     * that is outstanding or skipped, whose condition the run asks again,
     * is run on the lowest site that registers it and does not refuse it,
     * and on one that is blocked or did not answer the last time only
     * where there is no other. the filter of the job names the sites chosen.
     * the migrations of the sites stay as they are
     *
     * @param list<string>|null $extensions null for every extension
     *                                      a site registers
     * @param Limits $limits those of each call of a site, held within the ones
     *                       of the process that performs the job
     *
     * @return JobRecord the job, started and not performed (`JobControl`);
     *                   of no site where no migration is either
     *
     * @throws InvalidArgumentException when an extension
     *                                  id breaks its rule (`ExtensionId`)
     * @throws InvalidExtensionException when an extension named is registered
     *                                   on no site, as the last checks tell;
     *                                   when an extension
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
        return $this->jobs->start(
            ($this->prepareNetworkMigrateRun)(
                self::extensionIds($extensions),
                $limits,
            ),
        );
    }

    /**
     * starts a repair of the installation and the network alone,
     * as a client of the REST API
     * and `wp mihratsiia migration repair --network-only` do.
     * the core chooses the sites: each extension with an applied migration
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
     * @throws InvalidExtensionException when an extension named is registered
     *                                   on no site, as the last checks tell;
     *                                   when an extension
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
        return $this->jobs->start(
            ($this->prepareNetworkRepair)(
                self::extensionIds($extensions),
                null === $migration ? null : new MigrationName($migration),
                new Limits($lockWaitSeconds),
            ),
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
        return $this->extensionJobs->startAndPerform(
            new HandOverParameters(
                $this->siteId(),
                new ExtensionId($extension),
                new Limits($lockWaitSeconds),
            ),
            HandOverReport::class,
        )->answer;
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

        return $this->extensionJobs->startAndPerform(
            new ForgetParameters(
                $this->sites->servedId(),
                $extensionId,
                $this->installedCode->owner(
                    $extensionId,
                    OwnerKind::Plugin,
                    $pluginFile,
                ),
                new Limits($lockWaitSeconds),
            ),
            ForgetReport::class,
        )->answer;
    }

    /**
     * creates the file of a new migration in the directory the extension
     * registers for the kind of target, as `wp mihratsiia migration create`
     * does, and runs nothing. the directory is made where it is missing.
     *
     * the name of a migration is its place in the order they apply in,
     * so the core puts the day in UTC and a number before the words,
     * as `2026_01_31_000001_create_orders`, after every migration
     * the extension has or declares removed
     * (`Extension::withRemovedMigrations()`);
     * a repeatable one is `R__` and the words.
     *
     * the file is a `Migration` of the core's own, or one of the format
     * the adapter of the extension writes, where it is a `MigrationWriter`
     *
     * @param string $name what the migration does, as `create_orders`:
     *                     its name without the date and the number
     * @param TargetKind|null $targetKind what it applies to, null
     *                                    for the one kind the extension
     *                                    registers a directory for
     * @param bool $isReversible whether it has a `down()`,
     *                           which a rollback runs;
     *                           a repeatable one has none
     *
     * @throws InvalidArgumentException when the extension id or the name breaks
     *                                  its rule (`ExtensionId`,
     *                                  `MigrationName`), or a repeatable
     *                                  migration is to be reversible
     * @throws InvalidExtensionException when an extension
     *                                   is registered wrongly,
     *                                   the extension is not registered,
     *                                   it registers no directory
     *                                   for the kind, or several
     *                                   where none is given,
     *                                   or a directory of it is there
     *                                   and cannot be read
     * @throws InvalidMigrationFileException when a file of the extension
     *                                       is misnamed, the name is taken
     *                                       or declared removed, no name sorts
     *                                       after the last migration,
     *                                       or the file cannot be written
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function createMigration(
        string $extension,
        string $name,
        ?TargetKind $targetKind = null,
        MigrationCategory $category = MigrationCategory::Versioned,
        bool $isReversible = false,
    ): CreatedMigrationFile {
        return ($this->createMigrationFile)(
            new ExtensionId($extension),
            new NameWords($name),
            $targetKind,
            $category,
            $isReversible,
        );
    }

    private function site(): Filter
    {
        return $this->jobs->servedSite(self::OF_ANOTHER_SITE);
    }

    private function siteId(): SiteId
    {
        return $this->jobs->servedSiteId(self::OF_ANOTHER_SITE);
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
