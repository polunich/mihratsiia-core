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

namespace Polunich\Mihratsiia\Core\Job\Infrastructure;

use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Application\Delete\KnownDeletionRefusals;
use Polunich\Mihratsiia\Core\Job\Application\Kinds;
use Polunich\Mihratsiia\Core\Job\Application\Perform\IsBeingPerformed;
use Polunich\Mihratsiia\Core\Job\Application\Perform\KnownLockHolders;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Locks;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Perform;
use Polunich\Mihratsiia\Core\Job\Application\Perform\PerformStep;
use Polunich\Mihratsiia\Core\Job\Application\Perform\ServeNextSite;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Start;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Stop;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\UserHistory\EraseUserHistory;
use Polunich\Mihratsiia\Core\Job\Application\UserHistory\ReadUserHistory;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Composition as SharedComposition;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Composition as SiteComposition;

/**
 * the objects of `Job` for one process,
 * each built once over those of `Shared` and `Site`:
 * the schema of the jobs, the jobs and their sites, the use cases,
 * and what the modules that add kinds of job register with them:
 * the kinds (`$kinds`), the codecs of their parameters (`$parameters`),
 * who holds the lock as they know it (`$lockHolders`)
 * and why jobs must stay for the rows they keep (`$deletionRefusals`)
 */
final readonly class Composition
{
    /**
     * the version of the tables as this code creates them;
     * a release that changes a table raises it, with the upgrade that takes
     * the tables of the version before to it (`Schema`)
     */
    private const int SCHEMA_VERSION = 2;

    /**
     * the lowest version of the core that may use the tables at this version;
     * an upgrade that changes what older code reads or writes raises it
     * to the major version that brings the upgrade (`Schema`),
     * the first pre-release of it where one came before
     */
    private const string COMPATIBLE_CORE_VERSION = '1.0.0-rc.4';

    public Schema $schema;

    public Kinds $kinds;

    public StoredParameters $parameters;

    public KnownLockHolders $lockHolders;

    public KnownDeletionRefusals $deletionRefusals;

    public Jobs $jobs;

    public Start $start;

    public PerformStep $performStep;

    public Perform $perform;

    public StartAndPerform $startAndPerform;

    public Stop $stop;

    public Delete $delete;

    public Reader $reader;

    public ReadUserHistory $readUserHistory;

    public EraseUserHistory $eraseUserHistory;

    public function __construct(
        SharedComposition $shared,
        SiteComposition $site,
    ) {
        $connection = $shared->connection;
        $clock      = $shared->clock;

        $this->schema = new Schema(
            $connection,
            $shared->networkLock,
            $shared->processLimits,
            $shared->schemaVersions,
            $shared->databaseServer,
            $shared->coreVersion,
            QualifiedName::PLATFORM_NAMESPACE,
            'job',
            self::SCHEMA_VERSION,
            self::COMPATIBLE_CORE_VERSION,
            [WpdbJobs::table($connection), WpdbJobSites::table($connection)],
            [2 => WpdbJobs::renameTriggerOfPageLoad(...)],
        );
        $this->kinds            = new Kinds();
        $this->parameters       = new StoredParameters($site->fields);
        $this->lockHolders      = new KnownLockHolders();
        $this->deletionRefusals = new KnownDeletionRefusals();

        $jobs = new WpdbJobs(
            $connection,
            $this->schema,
            $this->parameters,
            $shared->networks,
            $shared->networkScope,
        );
        $this->jobs = $jobs;
        $sites      = new WpdbJobSites($connection, $this->schema);
        $locks      = new Locks($shared->networkLock);

        $isBeingPerformed = new IsBeingPerformed($locks, $clock);
        $serveNextSite    = new ServeNextSite(
            $jobs,
            $sites,
            $this->kinds,
            $this->lockHolders,
            $site->directory,
            $shared->networks,
            $site->serve,
            $locks,
            $shared->unitOfWork,
            $clock,
        );

        $this->start       = new Start($jobs, $site->directory, $clock);
        $this->performStep = new PerformStep($serveNextSite);
        $this->perform     = new Perform(
            $jobs,
            $sites,
            $serveNextSite,
            $locks,
            $clock,
            $shared->monotonicClock,
        );
        $this->startAndPerform = new StartAndPerform(
            $this->start,
            $this->perform,
        );
        $this->stop   = new Stop($jobs, $clock);
        $this->delete = new Delete(
            $jobs,
            $isBeingPerformed,
            $this->deletionRefusals,
            $this->lockHolders,
            $shared->networkLock,
            $shared->integrationEvents,
        );
        $this->reader = new Reader(
            $jobs,
            $sites,
            $this->kinds,
            $isBeingPerformed,
        );
        $this->readUserHistory  = new ReadUserHistory($jobs);
        $this->eraseUserHistory = new EraseUserHistory($jobs);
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
}
