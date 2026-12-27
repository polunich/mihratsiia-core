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

namespace Polunich\Mihratsiia\Core\Job\Domain\Sites;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the sites the jobs reached, one each per job. a site is changed
 * by the one step that claimed it or calls it again, so it is kept whole;
 * of several steps that call a waiting site again one takes it;
 * a step that finds it stalled changes it only where no call of it began
 * or ended since. a reader filters on the conclusion in the query,
 * as a job may reach every site of a large network
 */
interface JobSites
{
    /**
     * keeps the site as its last transition left it,
     * in place of the one of its job and id
     *
     * @throws DatabaseException
     */
    public function save(JobSite $site): void;

    /**
     * keeps a waiting site as it is called again, unless another step called
     * it since it was read
     *
     * @param JobSite $called the site as `JobSite::calledAgain()` left it
     *
     * @return bool whether the site was kept so, and is this step's to serve
     *
     * @throws DatabaseException
     */
    public function callAgain(JobSite $called): bool;

    /**
     * keeps a stalled site as it was left, unless a call of it began or ended
     * since it was read
     *
     * @param JobSite $left the stalled site as `JobSite::abandoned()` left it
     *
     * @return bool whether the site was kept so
     *
     * @throws DatabaseException
     */
    public function abandon(JobSite $left): bool;

    /**
     * @throws DatabaseException
     */
    public function find(JobId $jobId, SiteId $siteId): ?JobSite;

    /**
     * the sites of a job a query of their fields (`JobSiteFields`) keeps,
     * the id of the site ending every sort
     *
     * @return Page<JobSite> and how many the filter keeps
     *                       where they were asked to be counted
     *
     * @throws DatabaseException
     */
    public function page(JobId $jobId, Query $query): Page;

    /**
     * whether a site of the job is still served, or told to be called again
     *
     * @throws DatabaseException
     */
    public function hasRunning(JobId $jobId): bool;

    /**
     * how many calls of the sites of the job that began at the time
     * or after did not end yet
     *
     * @throws DatabaseException
     */
    public function callUnderWayCount(
        JobId $jobId,
        DateTimeImmutable $since,
    ): int;

    /**
     * the site of the lowest id that waits to be called again
     * (`JobSite::isWaiting()`), null where none waits
     *
     * @throws DatabaseException
     */
    public function firstWaiting(JobId $jobId): ?JobSite;

    /**
     * the sites of the job whose last call began before the time
     * and never ended
     *
     * @return list<JobSite> by site id
     *
     * @throws DatabaseException
     */
    public function stalled(JobId $jobId, DateTimeImmutable $before): array;
}
