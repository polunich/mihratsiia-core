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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job;

use Polunich\Mihratsiia\Core\Ledger\Application\AskSite;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedPart;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollbackJobPlanCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * reads what a rollback of a whole job would undo: the plan of each run on each
 * site, and above the sites, as a process that loads the code of its migrations
 * tells it. what was applied on a site that is gone, any process tells,
 * and refuses
 *
 * @internal
 */
final readonly class ReadJobRollbackPlan
{
    public function __construct(
        private FindAppliedParts $findAppliedParts,
        private AskSite $askSite,
        private Networks $networks,
        private Sites $sites,
    ) {}

    /**
     * a site that does not answer is kept with the reason
     * and not asked again; the others are still read
     *
     * @throws JobRollbackRefusedException when the job did not end
     * @throws DatabaseException
     */
    public function __invoke(JobId $jobId): JobRollbackPlan
    {
        return $this->ofParts($jobId, ($this->findAppliedParts)($jobId));
    }

    /**
     * the same of parts the caller found
     *
     * @param list<AppliedPart> $parts what is left of the job
     */
    public function ofParts(JobId $jobId, array $parts): JobRollbackPlan
    {
        $plans     = [];
        $unreached = [];

        foreach ($this->byAnsweringSite($parts) as [$siteId, $partsOfSite]) {
            if (isset($unreached[$siteId->value])) {
                continue;
            }

            try {
                $plans[] = $this->ask($siteId, $jobId, $partsOfSite);
            } catch (
                UnreachedException
                |InvalidExtensionException
                |ListenerFailedException
                |DatabaseException $exception
            ) {
                $unreached[$siteId->value] = Reason::of($exception);
            }
        }

        return new JobRollbackPlan(array_merge(...$plans), $unreached);
    }

    /**
     * the plans of what the runs of the job that a process of the site
     * executed left applied, on that site or elsewhere. each run of a job
     * is of one site of it, so its sites together tell the whole plan
     *
     * @return list<RollbackPlan> one for each run and each place,
     *                            in the order the rollback takes them
     *
     * @throws JobRollbackRefusedException when the job did not end
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    public function executedOn(JobId $jobId, SiteId $executingSiteId): array
    {
        $parts = $this->findAppliedParts->executedOn($jobId, $executingSiteId);
        $plans = [];

        foreach ($this->byAnsweringSite($parts) as [$siteId, $partsOfSite]) {
            $plans[] = $this->ask($siteId, $jobId, $partsOfSite);
        }

        return array_merge(...$plans);
    }

    /**
     * the parts beside the site whose process tells of them,
     * those that follow each other and are of one site together,
     * so that one call asks for them
     *
     * @param list<AppliedPart> $parts
     *
     * @return list<array{SiteId, list<AppliedPart>}>
     */
    private function byAnsweringSite(array $parts): array
    {
        $groups = [];

        foreach ($parts as $part) {
            $siteId = $part->siteId($this->networks)
                ?? $this->sites->servedId();
            $last = array_key_last($groups);

            if (null !== $last && $groups[$last][0]->equals($siteId)) {
                $groups[$last][1][] = $part;
            } else {
                $groups[] = [$siteId, [$part]];
            }
        }

        return $groups;
    }

    /**
     * @param list<AppliedPart> $parts
     *
     * @return list<RollbackPlan>
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    private function ask(SiteId $siteId, JobId $jobId, array $parts): array
    {
        $call = new RollbackJobPlanCall($jobId, $parts);

        return ($this->askSite)($siteId, $call)->plans;
    }
}
