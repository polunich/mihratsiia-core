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

namespace Polunich\Mihratsiia\Core\Job\Application\Read;

use Polunich\Mihratsiia\Core\Job\Application\Kinds;
use Polunich\Mihratsiia\Core\Job\Application\Perform\IsBeingPerformed;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSites;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the jobs as they are shown, a running one abandoned
 * where no process performs it any longer (`IsBeingPerformed`)
 *
 * @internal
 */
final readonly class Reader
{
    public function __construct(
        private Jobs $jobs,
        private JobSites $sites,
        private Kinds $kinds,
        private IsBeingPerformed $isBeingPerformed,
    ) {}

    /**
     * the jobs a query of their fields (`JobFields`) keeps,
     * the locks of the running ones asked about at once
     *
     * @return Page<View> and how many the filter keeps where they were asked
     *                    to be counted
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function page(Query $query): Page
    {
        $page        = $this->jobs->page($query);
        $isPerformed = $this->performedOf($page->items);

        return $page->map(
            fn(Job $job): View => $this->shown($job, $isPerformed),
        );
    }

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function find(JobId $jobId): ?View
    {
        $job = $this->jobs->find($jobId);

        return null === $job ? null : $this->view($job);
    }

    /**
     * the sites of a job a query of their fields (`JobSiteFields`) keeps
     *
     * @return Page<JobSite>
     *
     * @throws DatabaseException
     */
    public function sitesOf(JobId $jobId, Query $query): Page
    {
        return $this->sites->page($jobId, $query);
    }

    /**
     * the site as the job reached it, null where the job did not reach it
     *
     * @throws DatabaseException
     */
    public function siteOf(JobId $jobId, SiteId $siteId): ?JobSite
    {
        return $this->sites->find($jobId, $siteId);
    }

    /**
     * the job, read before, as it is shown now
     *
     * @throws LockUnavailableException
     */
    public function view(Job $job): View
    {
        return $this->shown($job, $this->performedOf([$job]));
    }

    private static function isRunning(Job $job): bool
    {
        return State::Running === $job->state;
    }

    /**
     * whether a process performs each running job of them
     *
     * @param list<Job> $jobs
     *
     * @return array<int, bool> by the value of the job id
     *
     * @throws LockUnavailableException
     */
    private function performedOf(array $jobs): array
    {
        return $this->isBeingPerformed->ofEach(
            array_values(array_filter($jobs, self::isRunning(...))),
        );
    }

    /**
     * @param array<int, bool> $isPerformed whether a process performs
     *                                      each running job,
     *                                      by the value of its id
     */
    private function shown(Job $job, array $isPerformed): View
    {
        $shown = self::isRunning($job) && ! $isPerformed[$job->id->value]
            ? $job->abandoned()
            : $job;

        return new View(
            $shown,
            $this->kinds->concurrency($shown->kind()),
            Policy::jobConclusion($shown),
        );
    }
}
