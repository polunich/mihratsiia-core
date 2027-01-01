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

namespace Polunich\Mihratsiia\Core\App\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\App\Application\ReadCopies;
use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Application\Perform\PerformStep;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Start;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Stop;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\ReadJobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Seed\Application\ReadOutcomes;
use Polunich\Mihratsiia\Core\Seed\Application\ReadRefusals;
use Polunich\Mihratsiia\Core\Seed\Application\ReadSeeds;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;

/**
 * @internal the use cases the REST API calls, each resolved when a request
 *           needs it and never while the REST API is declared, which happens
 *           without wordpress too, and the limits of work inside the request,
 *           which the composition root reads
 */
final readonly class UseCases
{
    /**
     * @param Closure(): GatherStatus $gatherStatus
     * @param Closure(): SiteDirectory $siteDirectory
     * @param Closure(): ReadStatusSummaries $readStatusSummaries
     * @param Closure(): ReadSiteOverview $readSiteOverview
     * @param Closure(): ReadNetworkOverview $readNetworkOverview
     * @param Closure(): ReadNetworkStatus $readNetworkStatus
     * @param Closure(): PrepareMigrateRun $prepareMigrateRun
     * @param Closure(): PrepareNetworkMigrateRun $prepareNetworkMigrateRun
     * @param Closure(): PrepareRepair $prepareRepair
     * @param Closure(): PrepareNetworkRepair $prepareNetworkRepair
     * @param Closure(): ReadRollbackPlan $readRollbackPlan
     * @param Closure(): ReadJobRollbackPlan $readJobRollbackPlan
     * @param Closure(): Start $startJob
     * @param Closure(): PerformStep $performJobStep
     * @param Closure(): Stop $stopJob
     * @param Closure(): Delete $deleteJobs
     * @param Closure(): Reader $readJobs
     * @param Closure(): RunReader $runReader
     * @param Closure(): ReadSeeds $readSeeds
     * @param Closure(): ReadOutcomes $readSeedOutcomes
     * @param Closure(): ReadRefusals $readSeedRefusals
     * @param Closure(): ReadCopies $readCopies
     * @param Closure(): Limits $requestLimits
     */
    public function __construct(
        public Closure $gatherStatus,
        public Closure $siteDirectory,
        public Closure $readStatusSummaries,
        public Closure $readSiteOverview,
        public Closure $readNetworkOverview,
        public Closure $readNetworkStatus,
        public Closure $prepareMigrateRun,
        public Closure $prepareNetworkMigrateRun,
        public Closure $prepareRepair,
        public Closure $prepareNetworkRepair,
        public Closure $readRollbackPlan,
        public Closure $readJobRollbackPlan,
        public Closure $startJob,
        public Closure $performJobStep,
        public Closure $stopJob,
        public Closure $deleteJobs,
        public Closure $readJobs,
        public Closure $runReader,
        public Closure $readSeeds,
        public Closure $readSeedOutcomes,
        public Closure $readSeedRefusals,
        public Closure $readCopies,
        public Closure $requestLimits,
    ) {}
}
