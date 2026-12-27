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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure;

use Polunich\Mihratsiia\Core\Job\Domain\Deletion\JobsDeleting;
use Polunich\Mihratsiia\Core\Job\Infrastructure\Composition as JobComposition;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\Check;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\CheckCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\RenewCheck;
use Polunich\Mihratsiia\Core\Ledger\Application\Entries\ForgetSite;
use Polunich\Mihratsiia\Core\Ledger\Application\Forget\Forget;
use Polunich\Mihratsiia\Core\Ledger\Application\Forget\ForgetCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\HandOver\HandOver;
use Polunich\Mihratsiia\Core\Ledger\Application\HandOver\HandOverCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Migrate;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\MigrateCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\PlanNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadChangedSite;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadLoadedRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadNetworkRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PlanNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\Repair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\RepairCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\RollBack;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\RollBackCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\CallMigration;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\EraseUserRuns;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RemoveJobHistory;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunDeletionRefusals;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunLockHolders;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\HasOutstandingMigrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStaleChecks;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\StatusCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Baselines;
use Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds\CheckJobKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds\RunJobKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Owners;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprints;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Standing;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\StaleCheckSource;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\TargetScope;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbEntries;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbOutcomes;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbOwners;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbRuns;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\CheckParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\ForgetParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\HandOverParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\MigrateNetworkParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\MigrateParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RepairNetworkParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RepairParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RollBackParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\CheckCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\ForgetCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\HandOverCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\MigrateCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RepairCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RollBackCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\StatusCallCodec;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Composition as MigrationComposition;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Composition as SharedComposition;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Site\Domain\Events\SiteForgotten;
use Polunich\Mihratsiia\Core\Site\Domain\Events\SiteUnreached;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Composition as SiteComposition;

/**
 * the objects of `Ledger` for one process, each built once
 * over those of `Shared`, `Migration` and `Site`: the schema of the ledger,
 * the runs and their outcomes, what each site last found, and the use cases
 */
final readonly class Composition
{
    /**
     * the version of the tables as this code creates them;
     * a release that changes a table raises it, with the upgrade that takes
     * the tables of the version before to it (`Schema`)
     */
    private const int SCHEMA_VERSION = 1;

    /**
     * the lowest version of the core that may use the tables at this version;
     * an upgrade that changes what older code reads or writes raises it
     * to the release that brings the upgrade (`Schema`),
     * the first pre-release of it where one came before
     */
    private const string COMPATIBLE_CORE_VERSION = '1.0.0-rc.1';

    public Schema $schema;

    public ReadStatus $readStatus;

    public Migrate $migrate;

    public Repair $repair;

    public RollBack $rollBack;

    public HandOver $handOver;

    public Forget $forget;

    public Owners $owners;

    public Ownership $ownership;

    public HasOutstandingMigrations $hasOutstandingMigrations;

    public ReadNetworkOverview $readNetworkOverview;

    public ReadNetworkStatus $readNetworkStatus;

    public PlanNetworkMigrateRun $planNetworkMigrateRun;

    public PlanNetworkRepair $planNetworkRepair;

    public RunReader $runReader;

    public ForgetSite $forgetSite;

    public StatusSummaries $statusSummaries;

    public ReadStatusSummaries $readStatusSummaries;

    public Registrations $registrations;

    public RemoveJobHistory $removeJobHistory;

    public EraseUserRuns $eraseUserRuns;

    public Check $check;

    public RenewCheck $renewCheck;

    public GatherStatus $gatherStatus;

    public ReadSiteOverview $readSiteOverview;

    /**
     * registers with `Site` what serves and carries the ledger's kinds of call:
     * a handler and a codec each,
     * the failure they explain (an extension registered wrongly),
     * the sources of the fields of the summaries
     * for a query of sites (`StatusSummaryFields`),
     * what the ledger forgets of a site wordpress deleted,
     * and why no process of a site could be asked, kept beside its summary;
     * and with `Job` its kinds of job:
     * what each asks and what its answer means, the codecs of their parameters,
     * who holds the lock where a run of the ledger does,
     * why jobs must stay for their runs, and what it removes as jobs go
     */
    public function __construct(
        SharedComposition $shared,
        MigrationComposition $migration,
        SiteComposition $site,
        JobComposition $job,
    ) {
        $connection = $shared->connection;

        $this->schema = new Schema(
            $connection,
            $shared->networkLock,
            $shared->processLimits,
            $shared->schemaVersions,
            $shared->databaseServer,
            $shared->coreVersion,
            Area::NAMESPACE_NAME,
            'ledger',
            self::SCHEMA_VERSION,
            self::COMPATIBLE_CORE_VERSION,
            [
                WpdbRuns::table($connection),
                WpdbEntries::table($connection),
                WpdbOutcomes::table($connection),
                WpdbStatusSummaries::table($connection),
                WpdbOwners::table($connection),
                WpdbRegistrations::table($connection),
            ],
            referencedSchemas: [$job->schema],
        );

        $entries = new WpdbEntries(
            $connection,
            $this->schema,
            $shared->unitOfWork,
            new TargetScope($shared->networkScope),
        );
        $runs = new WpdbRuns(
            $connection,
            $this->schema,
            $shared->networks,
            $shared->networkScope,
        );
        $outcomes  = new WpdbOutcomes($connection, $this->schema);
        $baselines = new Baselines(
            $entries,
            $shared->networks,
            $shared->sites,
            $shared->installationLock,
            $shared->clock,
        );
        $this->owners = new WpdbOwners($connection, $this->schema);

        $ownership = new Ownership(
            $this->owners,
            $migration->installedCode,
            $shared->sites,
            $site->directory,
        );
        $this->ownership = $ownership;
        $history         = new RunHistory(
            $runs,
            $outcomes,
            $entries,
            $shared->networkLock,
            $shared->sites,
            $shared->networks,
            $shared->unitOfWork,
            $shared->clock,
            $shared->eventBus,
        );

        $refusedExtensions = new RefusedExtensions(
            $migration->registry,
            $migration->files,
            $ownership,
            $baselines,
            $entries,
        );

        $this->readStatus = new ReadStatus(
            $refusedExtensions,
            $migration->presences,
            $entries,
            $shared->sites,
            $shared->networks,
        );
        $callMigration = new CallMigration(
            $migration->queryGuard,
            $shared->sites,
        );
        $this->migrate = new Migrate(
            $refusedExtensions,
            $migration->presences,
            $entries,
            $shared->networkLock,
            $shared->installationLock,
            $shared->sites,
            $shared->networks,
            $site->newSites,
            $migration->resolver,
            $callMigration,
            $history,
            $shared->clock,
            $shared->monotonicClock,
            $shared->eventBus,
        );
        $this->repair = new Repair(
            $migration->registry,
            $migration->files,
            $entries,
            $shared->installationLock,
            $shared->sites,
            $shared->networks,
            $history,
            $ownership,
        );
        $this->rollBack = new RollBack(
            $migration->registry,
            $migration->files,
            $entries,
            $runs,
            $shared->networkLock,
            $shared->installationLock,
            $shared->sites,
            $shared->networks,
            $migration->resolver,
            $callMigration,
            $history,
            $shared->clock,
            $shared->monotonicClock,
            $shared->eventBus,
            $ownership,
        );
        $this->handOver = new HandOver(
            $migration->registry,
            $shared->installationLock,
            $history,
            $ownership,
        );
        $this->forget = new Forget(
            $migration->registry,
            $shared->installationLock,
            $history,
            $entries,
            $ownership,
        );
        $this->hasOutstandingMigrations = new HasOutstandingMigrations(
            $migration->registry,
            $migration->files,
            $migration->presences,
            $entries,
            $baselines,
            $ownership,
            $shared->networks,
        );
        $this->runReader = new RunReader(
            $runs,
            $outcomes,
            $shared->networkLock,
        );
        $this->forgetSite = new ForgetSite(
            $entries,
            $shared->networks,
            $shared->networkLock,
        );
        $this->eraseUserRuns = new EraseUserRuns($runs);
        $statusSummaries     = new WpdbStatusSummaries(
            $connection,
            $this->schema,
            $shared->unitOfWork,
            $shared->coreTables,
            $shared->sites,
            $shared->networks,
            $shared->networkScope,
        );
        $this->statusSummaries = $statusSummaries;
        $this->registrations   = new WpdbRegistrations(
            $connection,
            $this->schema,
            $shared->networkScope,
        );
        $recordedExtensions = new RecordedExtensions(
            $migration->installedCode,
            $refusedExtensions,
        );
        $fingerprints = new Fingerprints(
            $migration->installedCode,
            $migration->presences,
            $migration->files,
        );
        $readRegistrations = new ReadRegistrations(
            $migration->installedCode,
            $migration->presences,
            $recordedExtensions,
            $fingerprints,
        );
        $readLoadedRegistrations = new ReadLoadedRegistrations(
            $migration->registry,
            $baselines,
            $readRegistrations,
            $migration->loadedCode,
            $shared->sites,
        );
        $this->check = new Check(
            $statusSummaries,
            $this->registrations,
            $refusedExtensions,
            $this->readStatus,
            $readRegistrations,
            $migration->loadedCode,
            $shared->sites,
            $shared->clock,
            $shared->unitOfWork,
        );
        $this->readNetworkStatus = new ReadNetworkStatus(
            new ReadNetworkRegistrations(
                $this->registrations,
                $recordedExtensions,
                $readLoadedRegistrations,
            ),
            new Standing(
                $migration->installedCode,
                $migration->presences,
                $site->directory,
            ),
            $this->readStatus,
            $entries,
            $statusSummaries,
            $site->directory,
            $shared->networks,
        );
        $this->planNetworkMigrateRun = new PlanNetworkMigrateRun(
            $this->readNetworkStatus,
        );
        $this->planNetworkRepair = new PlanNetworkRepair(
            $this->readNetworkStatus,
        );
        $this->readNetworkOverview = new ReadNetworkOverview(
            $site->directory,
            $statusSummaries,
            $this->readNetworkStatus,
        );
        $this->gatherStatus = new GatherStatus(
            $site->serve,
            $shared->sites,
            $site->directory,
        );
        $this->readSiteOverview    = new ReadSiteOverview($this->gatherStatus);
        $this->readStatusSummaries = new ReadStatusSummaries(
            $statusSummaries,
            $site->directory,
        );
        $readChangedSite = new ReadChangedSite(
            $readLoadedRegistrations,
            $this->registrations,
            $shared->sites,
        );
        $this->renewCheck = new RenewCheck(
            $statusSummaries,
            $readChangedSite,
            $this->check,
            $migration->loadedCode,
            $shared->sites,
        );
        $readStaleChecks = new ReadStaleChecks(
            $this->registrations,
            $recordedExtensions,
            $fingerprints,
            $statusSummaries,
            $migration->installedCode,
            $migration->presences,
            $shared->clock,
            $readChangedSite,
        );
        $this->removeJobHistory = new RemoveJobHistory($runs);

        // one call a kind: each registration infers the classes of its own kind
        $site->serveHere->register(new StatusCallHandler($this->readStatus));
        $site->serveHere->register(new CheckCallHandler($this->check));
        $site->serveHere->register(
            new MigrateCallHandler(
                $this->migrate,
                $this->check,
                $shared->sites,
                $site->newSites,
            ),
        );
        $site->serveHere->register(
            new RepairCallHandler($this->repair, $this->check),
        );
        $site->serveHere->register(
            new RollBackCallHandler($this->rollBack, $this->check),
        );
        $site->serveHere->register(
            new HandOverCallHandler($this->handOver, $this->check),
        );
        $site->serveHere->register(
            new ForgetCallHandler($this->forget, $this->check),
        );

        $site->codec->register(new StatusCallCodec());
        $site->codec->register(new CheckCallCodec());
        $site->codec->register(new MigrateCallCodec());
        $site->codec->register(new RepairCallCodec());
        $site->codec->register(new RollBackCallCodec());
        $site->codec->register(new HandOverCallCodec());
        $site->codec->register(new ForgetCallCodec());

        $site->codec->failures->register(
            Area::NAMESPACE_NAME . '/invalid_extension',
            InvalidExtensionException::class,
            static fn(Reason $reason, string $words): InvalidExtensionException
                => new InvalidExtensionException($reason, $words),
        );

        $site->fieldSources->register($statusSummaries->fieldSource());
        $site->fieldSources->register(
            new StaleCheckSource(
                $connection,
                $this->schema,
                $shared->networks,
                $readStaleChecks->__invoke(...),
            )->fieldSource(),
        );

        $shared->integrationEvents->subscribe(
            SiteForgotten::class,
            $this->forgetDeletedSite(...),
        );
        $shared->integrationEvents->subscribe(
            SiteUnreached::class,
            static fn(SiteUnreached $event) => $statusSummaries->recordError(
                $event->siteId,
                $event->reason,
            ),
        );

        $job->kinds->register(new CheckJobKind());
        $job->kinds->register(RunJobKind::migrate());
        $job->kinds->register(RunJobKind::migrateNetwork());
        $job->kinds->register(RunJobKind::repair());
        $job->kinds->register(RunJobKind::repairNetwork());
        $job->kinds->register(RunJobKind::rollBack());
        $job->kinds->register(RunJobKind::handOver());
        $job->kinds->register(RunJobKind::forget());

        $job->parameters->register(new CheckParametersCodec());
        $job->parameters->register(new MigrateParametersCodec());
        $job->parameters->register(new MigrateNetworkParametersCodec());
        $job->parameters->register(new RepairParametersCodec());
        $job->parameters->register(new RepairNetworkParametersCodec());
        $job->parameters->register(new RollBackParametersCodec());
        $job->parameters->register(new HandOverParametersCodec());
        $job->parameters->register(new ForgetParametersCodec());

        $job->lockHolders->add(new RunLockHolders($this->runReader));
        $job->deletionRefusals->add(new RunDeletionRefusals($runs));

        $removeJobHistory = $this->removeJobHistory;
        $shared->integrationEvents->subscribe(
            JobsDeleting::class,
            static fn(JobsDeleting $event) => $removeJobHistory($event->jobIds),
        );
    }

    /**
     * removes what the module keeps: its tables with the version
     * of their schema
     *
     * @throws DatabaseException
     */
    public function dropTables(): void
    {
        $this->schema->drop();
    }

    /**
     * @throws LockHeldException when another run holds the lock past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function forgetDeletedSite(SiteForgotten $event): void
    {
        $this->statusSummaries->remove($event->siteId);
        $this->registrations->remove($event->siteId);
        ($this->forgetSite)($event->siteId, $event->limits);
    }
}
