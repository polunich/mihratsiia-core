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

namespace Polunich\Mihratsiia\Core\Job\Presentation\PublicApi;

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\ExplainedStoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FilterVisitor;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;

/**
 * @internal reads a job and a site of it into the records code outside the core
 *           and WP-CLI are shown:
 *           the parameters of a job and the filter of its sites are written
 *           as the REST API writes them, the parameters with their `kind`
 */
final readonly class JobRecords
{
    /**
     * @param Closure(Parameters<object>): array<string, mixed> $parameters
     * @param FilterVisitor<array<string, mixed>> $filterEncoder
     */
    public function __construct(
        private Closure $parameters,
        private FilterVisitor $filterEncoder,
    ) {}

    public function ofJob(View $view): JobRecord
    {
        $job = $view->job;

        return new JobRecord(
            $job->id->value,
            $job->networkId->value,
            ($this->parameters)($job->parameters),
            $job->parameters->siteFilter?->accept($this->filterEncoder),
            $job->state,
            $view->conclusion,
            $view->concurrency,
            $job->siteCount,
            $job->totals->finishedCount,
            $job->totals->completedCount,
            $job->totals->unreachedCount,
            $job->totals->incompleteCount,
            $job->origin->entryPoint,
            $job->origin->trigger,
            $job->origin->userId,
            UserName::of($job->origin->userId),
            $job->stoppage?->cause,
            $job->stoppage instanceof ExplainedStoppage
                ? $job->stoppage->reason
                : null,
            $job->startTime,
            $job->activityTime,
            $job->finishTime,
        );
    }

    /**
     * @param View $view the job as the step left it
     */
    public function ofStep(Step $step, View $view): StepRecord
    {
        return new StepRecord(
            $this->ofJob($view),
            $step->siteId?->value,
            $step->siteState,
            $step->siteConclusion,
            callsAgain: $step->callsAgain(),
            hasSitesLeft: $step->hasSitesLeft,
            reason: $step->reason,
        );
    }

    public function ofSite(JobSite $site): JobSiteRecord
    {
        return new JobSiteRecord(
            $site->jobId->value,
            $site->id->value,
            $site->state,
            $site->conclusion,
            $site->callCount,
            $site->reason,
            $site->startTime,
            $site->finishTime,
        );
    }
}
