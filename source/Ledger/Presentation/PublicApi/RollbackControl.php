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
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\PrepareJobRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\ReadJobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\PlanRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * rolls the migrations of the extensions back for code outside the core:
 * one migrate run on this process's own site, or every run of a job,
 * and tells beforehand what a rollback would undo.
 *
 * - `rollBack()` is a job of this site, performed at once
 *   within the limits of this process, and hands back what it did
 * - `startJobRollback()` starts the next job that undoes the runs of another
 *   one and hands it back at once, with none of its sites served:
 *   `JobControl` performs it. it is called again until none is left
 * - `plan()`, `sitePlan()`, `runPlan()` and `jobPlan()` record nothing
 *
 * every call sees the network of this process alone.
 *
 * `rollBack()` and `plan()` are of the site whose plugins and theme
 * this process loaded. `switch_to_blog()` loads none,
 * so until `restore_current_blog()` they throw a `LogicException`
 *
 * @api
 */
final readonly class RollbackControl
{
    /**
     * the method that takes a site by its id, for the message of a call
     * made while the process is switched to another one
     */
    private const string OF_ANOTHER_SITE
        = 'sitePlan() tells what a rollback there would undo';

    public function __construct(
        private PlanRollback $planRollback,
        private ReadRollbackPlan $readRollbackPlan,
        private ReadJobRollbackPlan $readJobRollbackPlan,
        private PrepareJobRollback $prepareJobRollback,
        private JobStarter $jobs,
        private ExtensionJobStarter $extensionJobs,
    ) {}

    /**
     * undoes one migrate run: its versioned migrations, the newest first.
     * each is `State::RolledBack` from then, and the next migrate run applies
     * it again. one that cannot be undone refuses the whole rollback,
     * which then undoes none and tells why in the refusals of its report.
     * the time limit of this process stops it between two migrations,
     * or two steps of a `BatchedReversible` one:
     * its report is not complete then (`isComplete()`),
     * and a rollback of the same run (`RollBackReport::$undoneRunId`)
     * goes on with what is left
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
        return $this->extensionJobs->startAndPerform(
            new RollBackParameters(
                $this->jobs->servedSite(self::OF_ANOTHER_SITE),
                self::nullableRunId($runId),
                new Limits($lockWaitSeconds),
                callsSitesAgain: false,
            ),
            RollBackReport::class,
        )->answer;
    }

    /**
     * what `rollBack()` would undo in this process, undoing nothing:
     * the migrations in the order it would take them, and why it would refuse,
     * as `wp mihratsiia migration rollback --dry-run`
     * and the REST API read them. no lock is taken, so a run of another process
     * may change it before a rollback reads it again
     *
     * @param int|null $runId null for the latest migrate run that applied
     *                        a versioned migration of a registered extension
     *
     * @throws LogicException while code keeps this process switched
     *                        to another site (`switch_to_blog()`)
     * @throws InvalidArgumentException when the id breaks its rule (`RunId`)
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
    public function plan(?int $runId = null): RollbackPlan
    {
        $this->jobs->servedSiteId(self::OF_ANOTHER_SITE);

        return ($this->planRollback)(self::nullableRunId($runId));
    }

    /**
     * what `rollBack()` would undo on a site, of the latest migrate run there,
     * as `plan()` tells it of this one: a process that loads the code
     * of the site reads it, so nothing of the site
     * has to be loaded in this one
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
    public function sitePlan(int $siteId): RollbackPlan
    {
        return $this->readRollbackPlan->ofSite(new SiteId($siteId));
    }

    /**
     * what a rollback of one migrate run would undo on the site of the run,
     * whichever site this process serves: a process that loads the code
     * of that site reads it, as of `sitePlan()`.
     * a run the history does not hold has nothing to undo
     *
     * @throws InvalidArgumentException when the id breaks its rule (`RunId`)
     * @throws UnreachedException when no process of the site answered
     * @throws InvalidExtensionException when an extension is registered
     *                                   wrongly on the site, or extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     * @throws ListenerFailedException when a listener
     *                                 of `mihratsiia_migration_register`
     *                                 threw anything
     *                                 other than an `InvalidExtensionException`
     */
    public function runPlan(int $runId): RollbackPlan
    {
        return $this->readRollbackPlan->ofRun(new RunId($runId));
    }

    /**
     * what a rollback of every migrate run of a job would undo,
     * as `wp mihratsiia migration rollback --job=<id> --dry-run` reads it:
     * on each site the job left a migration on, and above the sites.
     * a process of each such site reads its part,
     * so the call takes as long as all of them do to answer.
     * a job that left nothing, or that the network does not have, has no plan
     *
     * @throws InvalidArgumentException when the id is not above 0
     * @throws JobRollbackRefusedException when the job is neither completed
     *                                     nor stopped
     * @throws DatabaseException
     */
    public function jobPlan(int $jobId): JobRollbackPlan
    {
        return ($this->readJobRollbackPlan)(new JobId($jobId));
    }

    /**
     * starts the next job of the rollback of a whole job,
     * and hands it back with nothing undone yet,
     * as `Migrator::startMigrateRun()` does: `JobControl` performs it.
     * first come the sites the job left a migration on,
     * then the network and the installation, in one job or several.
     * start and perform one after another until none is left, and go on
     * only where the last one completed with a success:
     * a site that fails or refuses stops its job, and the next one would begin
     * with that site again.
     * `wp mihratsiia migration rollback --job=<id>` does so.
     * each call reads the plan of what is left (`jobPlan()`) first,
     * from a process of each site it is left on, and starts no job where that
     * plan is refused: no part is undone of what cannot be undone whole
     *
     * @param int $jobId the job whose migrate runs to undo
     * @param int $lockWaitSeconds how long each call of a site is to wait
     *                             for another process to let go of the lock
     *
     * @return JobRecord|null null where nothing of the job is left to undo
     *
     * @throws InvalidArgumentException when the id is not above 0,
     *                                  or the wait is negative
     * @throws JobRollbackRefusedException when the job to undo is neither
     *                                     completed nor stopped, or the plan
     *                                     of what is left of it is refused,
     *                                     which the exception keeps
     * @throws ParametersTooLargeException never: the sites past those
     *                                     that a job keeps are left
     *                                     to the next one
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function startJobRollback(
        int $jobId,
        int $lockWaitSeconds = 0,
    ): ?JobRecord {
        $parameters = ($this->prepareJobRollback)(
            new JobId($jobId),
            new Limits($lockWaitSeconds),
        );

        return null === $parameters ? null : $this->jobs->start($parameters);
    }

    /**
     * @throws InvalidArgumentException when the id breaks its rule
     */
    private static function nullableRunId(?int $runId): ?RunId
    {
        return null === $runId ? null : new RunId($runId);
    }
}
