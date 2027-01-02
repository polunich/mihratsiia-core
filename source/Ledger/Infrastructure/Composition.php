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
use Polunich\Mihratsiia\Core\Ledger\Application\AskSite;
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\ForgetSeenCode;
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\MigrateUnseenCode;
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\ReadUnseenCode;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\Check;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\CheckCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\PrepareExtensionCheck;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\RenewCheck;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\FindEarlyDependents;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\ReadUnmetDependencies;
use Polunich\Mihratsiia\Core\Ledger\Application\Entries\ForgetSite;
use Polunich\Mihratsiia\Core\Ledger\Application\Forget\Forget;
use Polunich\Mihratsiia\Core\Ledger\Application\Forget\ForgetCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\HandOver\HandOver;
use Polunich\Mihratsiia\Core\Ledger\Application\HandOver\HandOverCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\ApplyMigration;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\ChangesInstallation;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareAutomaticRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Migrate;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\MigrateCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\RecordDependencies;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\RecordRemovals;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\FindExtensionSite;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\Fingerprints;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadChangedSite;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadLoadedRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadNetworkRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\RequireExtensionSites;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\Repair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\RepairCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\FindAppliedParts;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\PrepareJobRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\ReadJobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\RollBackJob;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\RollBackJobCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\RollbackJobPlanCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\CheckDependents;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\CheckRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\FindUndoneRun;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\PlanRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadUndoneEntries;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\RollbackPlanCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\RollBack;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\RollBackCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\UndoRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\EraseUserRuns;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RemoveJobHistory;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunDeletionRefusals;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunLockHolders;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\AskCondition;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\IsApplicable;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\FindUnmigratedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\HasOutstandingMigrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadTargetStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\StatusCallHandler;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries\ReadStaleChecks;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Application\Walk\IsBatched;
use Polunich\Mihratsiia\Core\Ledger\Application\Walk\StartRunWalk;
use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\Baselines;
use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\ReadHistoryTable;
use Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds\CheckJobKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds\RollBackJobKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\JobKinds\RunJobKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Owners;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Standing;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\RelyingRows;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\StaleCheckSource;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\TargetScope;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbAppliedParts;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbDependencies;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbEntries;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbOutcomes;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbOwners;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbRuns;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbSkips;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database\WpdbStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\CheckParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\ForgetParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\HandOverParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\MigrateNetworkParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\MigrateParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RepairNetworkParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RepairParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RollBackJobParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RollBackNetworkParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters\RollBackParametersCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\CheckCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\ForgetCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\HandOverCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\MigrateCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RepairCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RollBackCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RollBackJobCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RollbackJobPlanCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\RollbackPlanCallCodec;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire\StatusCallCodec;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Composition as MigrationComposition;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Composition as SharedComposition;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\SiteTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation\SiteOptions;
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
    private const int SCHEMA_VERSION = 7;

    /**
     * the lowest version of the core that may use the tables at this version;
     * an upgrade that changes what older code reads or writes raises it
     * to the major version that brings the upgrade (`Schema`),
     * the first pre-release of it where one came before
     */
    private const string COMPATIBLE_CORE_VERSION = '1.0.0-rc.4';

    public Schema $schema;

    public ReadStatus $readStatus;

    public Migrate $migrate;

    public Repair $repair;

    public RollBack $rollBack;

    public PlanRollback $planRollback;

    public ReadRollbackPlan $readRollbackPlan;

    public PrepareJobRollback $prepareJobRollback;

    public ReadJobRollbackPlan $readJobRollbackPlan;

    public HandOver $handOver;

    public Forget $forget;

    public Owners $owners;

    public Ownership $ownership;

    public HasOutstandingMigrations $hasOutstandingMigrations;

    public ReadNetworkOverview $readNetworkOverview;

    public ReadNetworkStatus $readNetworkStatus;

    public PrepareExtensionCheck $prepareExtensionCheck;

    public RequireExtensionSites $requireExtensionSites;

    public PrepareMigrateRun $prepareMigrateRun;

    public MigrateUnseenCode $migrateUnseenCode;

    public ForgetSeenCode $forgetSeenCode;

    public PrepareNetworkMigrateRun $prepareNetworkMigrateRun;

    public PrepareRepair $prepareRepair;

    public PrepareNetworkRepair $prepareNetworkRepair;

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

    public FindUnmigratedExtensions $findUnmigratedExtensions;

    private OptionSeenCode $seenCode;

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
        $connection     = $shared->connection;
        $this->seenCode = self::seenCode($shared);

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
                WpdbSkips::table($connection),
                WpdbDependencies::table($connection),
            ],
            [
                2 => static fn(Connection $connection)
                    => $connection->create(WpdbSkips::table($connection)),
                3 => WpdbOutcomes::addTargetCount(...),
                4 => WpdbDependencies::create(...),
                5 => WpdbRuns::tellCompletenessOfRollbacks(...),
                6 => WpdbEntries::addApplyingRun(...),
                7 => WpdbRuns::renameTriggerOfPageLoad(...),
            ],
            referencedSchemas: [$job->schema],
        );

        $targetScope = new TargetScope($shared->networkScope);
        $relyingRows = new RelyingRows($connection, $targetScope);
        $entries     = new WpdbEntries(
            $connection,
            $this->schema,
            $shared->unitOfWork,
            $targetScope,
            $relyingRows,
        );
        $skips        = new WpdbSkips($connection, $this->schema, $targetScope);
        $dependencies = new WpdbDependencies(
            $connection,
            $this->schema,
            $relyingRows,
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
            new ReadHistoryTable(
                $migration->historyTables,
                $migration->files,
                $shared->networks,
            ),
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
        $this->forgetSeenCode = new ForgetSeenCode($runs, $this->seenCode);

        $unappliedRemovals = new UnappliedRemovals($skips);
        $refusedExtensions = new RefusedExtensions(
            $migration->registry,
            $migration->files,
            $ownership,
            $baselines,
            $entries,
            $unappliedRemovals,
            $shared->networks,
        );

        $askCondition = new AskCondition($migration->callAtTarget);
        $isApplicable = new IsApplicable(
            $migration->resolver,
            $askCondition,
        );
        $readTargetStatus = new ReadTargetStatus(
            $migration->registry,
            $isApplicable,
            $skips,
            $shared->sites,
        );
        $this->findUnmigratedExtensions = new FindUnmigratedExtensions(
            $refusedExtensions,
            $migration->presences,
            $entries,
            $readTargetStatus,
            $shared->networks,
        );
        $readUnmetDependencies = new ReadUnmetDependencies(
            $migration->presences,
            $entries,
            $unappliedRemovals,
            $shared->networks,
        );
        $isBatched    = new IsBatched($migration->resolver);
        $startRunWalk = new StartRunWalk(
            $readUnmetDependencies,
            $migration->presences,
            $shared->networks,
            $isBatched,
        );
        $findEarlyDependents = new FindEarlyDependents($entries);

        $this->readStatus = new ReadStatus(
            $refusedExtensions,
            $migration->presences,
            $entries,
            $readTargetStatus,
            $startRunWalk,
            $findEarlyDependents,
            $shared->sites,
            $shared->networks,
        );
        $recordDependencies = new RecordDependencies(
            $dependencies,
            $shared->networks,
        );
        $changesInstallation = new ChangesInstallation(
            $entries,
            $isBatched,
            $isApplicable,
            $recordDependencies,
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
            $startRunWalk,
            new ApplyMigration(
                $entries,
                $skips,
                $migration->resolver,
                $migration->callAtTarget,
                $migration->takeSteps,
                $askCondition,
                $findEarlyDependents,
                $history,
                $shared->clock,
                $shared->monotonicClock,
                $shared->eventBus,
            ),
            new RecordRemovals($entries, $history, $shared->clock),
            $recordDependencies,
            $changesInstallation,
            $isApplicable,
            $history,
            $shared->monotonicClock,
        );
        $this->repair = new Repair(
            $migration->registry,
            $migration->files,
            $entries,
            $skips,
            $shared->installationLock,
            $history,
            $ownership,
        );

        $findUndoneRun = new FindUndoneRun(
            $migration->registry,
            $entries,
            $runs,
        );
        $readUndoneEntries = new ReadUndoneEntries($entries, $runs);
        $checkRollback     = new CheckRollback(
            $readUndoneEntries,
            $outcomes,
            $migration->files,
            $migration->resolver,
            $shared->sites,
            $shared->networks,
            new CheckDependents($entries, $dependencies, $shared->networks),
        );
        $this->planRollback = new PlanRollback(
            $findUndoneRun,
            $checkRollback,
            $ownership,
        );
        $undoRun = new UndoRun(
            $readUndoneEntries,
            $checkRollback,
            $entries,
            $dependencies,
            $shared->networkLock,
            $shared->installationLock,
            $shared->networks,
            $migration->callAtTarget,
            $migration->takeSteps,
            $history,
            $shared->clock,
            $shared->monotonicClock,
            $shared->eventBus,
            $ownership,
        );
        $this->rollBack = new RollBack($findUndoneRun, $history, $undoRun);

        $appliedParts = new WpdbAppliedParts(
            $connection,
            $this->schema,
            $shared->networkScope,
        );
        $rollBackJob = new RollBackJob(
            $appliedParts,
            $findUndoneRun,
            $undoRun,
            $shared->networks,
            $shared->sites,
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
            $skips,
            $ownership,
        );
        $this->hasOutstandingMigrations = new HasOutstandingMigrations(
            $migration->registry,
            $migration->files,
            $migration->presences,
            $entries,
            $baselines,
            $ownership,
            $readTargetStatus,
            $unappliedRemovals,
            $shared->networks,
        );
        $this->runReader = new RunReader(
            $runs,
            $outcomes,
            $shared->networkLock,
        );
        $this->forgetSite = new ForgetSite(
            $entries,
            $skips,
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
            $entries,
            $readUnmetDependencies,
            $shared->networks,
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
        $standing = new Standing(
            $migration->installedCode,
            $migration->presences,
            $site->directory,
        );
        $this->readNetworkStatus = new ReadNetworkStatus(
            new ReadNetworkRegistrations(
                $this->registrations,
                $recordedExtensions,
                $readLoadedRegistrations,
            ),
            $standing,
            $this->readStatus,
            $entries,
            $statusSummaries,
            $site->directory,
            $shared->networks,
        );
        $findExtensionSite = new FindExtensionSite(
            $this->registrations,
            $recordedExtensions,
            $readLoadedRegistrations,
            $standing,
            $site->directory,
        );
        $this->requireExtensionSites = new RequireExtensionSites(
            $findExtensionSite,
            $site->directory,
        );
        $this->prepareExtensionCheck = new PrepareExtensionCheck(
            $findExtensionSite,
            $shared->sites,
            $site->directory,
        );
        $this->prepareMigrateRun = new PrepareMigrateRun(
            $this->requireExtensionSites,
        );
        $this->migrateUnseenCode = new MigrateUnseenCode(
            $shared->networkLock,
            $this->seenCode,
            new PrepareAutomaticRun(
                $migration->registry,
                $refusedExtensions,
                $this->readStatus,
                $changesInstallation,
                $shared->installationLock,
                $shared->sites,
            ),
            $job->startAndPerform,
            $shared->clock,
        );
        $this->prepareNetworkMigrateRun = new PrepareNetworkMigrateRun(
            $this->requireExtensionSites,
            $this->readNetworkStatus,
        );
        $this->prepareRepair        = new PrepareRepair($this->requireExtensionSites);
        $this->prepareNetworkRepair = new PrepareNetworkRepair(
            $this->requireExtensionSites,
            $this->readNetworkStatus,
        );
        $this->readNetworkOverview = new ReadNetworkOverview(
            $site->directory,
            $statusSummaries,
            $this->readNetworkStatus,
        );

        $askSite            = new AskSite($site->serve, $site->directory);
        $this->gatherStatus = new GatherStatus(
            $askSite,
            $shared->sites,
            $site->directory,
        );
        $this->readRollbackPlan = new ReadRollbackPlan(
            $askSite,
            $this->planRollback,
            $readUndoneEntries,
            $runs,
            $shared->networks,
        );
        $findAppliedParts          = new FindAppliedParts($job->jobs, $appliedParts);
        $this->readJobRollbackPlan = new ReadJobRollbackPlan(
            $findAppliedParts,
            $askSite,
            $shared->networks,
            $shared->sites,
        );
        $this->prepareJobRollback = new PrepareJobRollback(
            $findAppliedParts,
            $this->readJobRollbackPlan,
            $job->jobs,
            $shared->networks,
            $shared->sites,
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
            new RollbackPlanCallHandler($this->planRollback),
        );
        $site->serveHere->register(
            new RollBackJobCallHandler($rollBackJob, $this->check),
        );
        $site->serveHere->register(
            new RollbackJobPlanCallHandler($this->planRollback),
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
        $site->codec->register(new RollbackPlanCallCodec());
        $site->codec->register(new RollBackJobCallCodec());
        $site->codec->register(new RollbackJobPlanCallCodec());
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
        $job->kinds->register(RollBackJobKind::ofSites());
        $job->kinds->register(RollBackJobKind::ofNetwork());
        $job->kinds->register(RunJobKind::handOver());
        $job->kinds->register(RunJobKind::forget());

        $job->parameters->register(new CheckParametersCodec());
        $job->parameters->register(new MigrateParametersCodec());
        $job->parameters->register(new MigrateNetworkParametersCodec());
        $job->parameters->register(new RepairParametersCodec());
        $job->parameters->register(new RepairNetworkParametersCodec());
        $job->parameters->register(new RollBackParametersCodec());
        $job->parameters->register(new RollBackJobParametersCodec());
        $job->parameters->register(new RollBackNetworkParametersCodec());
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
     * what every request asks, built with no other object of the module
     */
    public static function readUnseenCode(
        SharedComposition $shared,
        MigrationComposition $migration,
    ): ReadUnseenCode {
        return new ReadUnseenCode(
            $migration->loadedCode,
            $migration->registry,
            $migration->files,
            self::seenCode($shared),
            $shared->clock,
            $shared->coreVersion,
        );
    }

    /**
     * removes what the module keeps in the options of each site
     *
     * @throws DatabaseException
     */
    public function removeOptions(): void
    {
        $this->seenCode->removeEverywhere();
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

    private static function seenCode(SharedComposition $shared): OptionSeenCode
    {
        return new OptionSeenCode(
            $shared->sites,
            new SiteOptions(
                $shared->connection,
                new SiteTables($shared->connection),
            ),
            $shared->connection,
            $shared->coreTables,
        );
    }
}
