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

namespace Polunich\Mihratsiia\Core\Job\Domain;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\Stoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the jobs of the network this process serves (`Networks`): it starts a job
 * there, and one of another network is to it a job that does not exist,
 * but where the process serves the main network, which has those
 * of a network that is gone too.
 * a job is read with what the rows of its sites came to (`JobSites`)
 * and with its latest activity, the latest moment it or a site of it recorded.
 * a job changes only where it stands as the caller read it,
 * so steps under way at the same time agree
 */
interface Jobs
{
    /**
     * whether a job keeps the parameters: what it writes of them has a limit,
     * past which `start()` refuses them
     *
     * @param Parameters<object> $parameters
     */
    public function canKeep(Parameters $parameters): bool;

    /**
     * records a job running over as many sites as its filter keeps now
     *
     * @param Parameters<object> $parameters
     *
     * @throws ParametersTooLargeException when what the job covers
     *                                     takes more than a job keeps,
     *                                     which records nothing
     * @throws DatabaseException
     */
    public function start(
        Parameters $parameters,
        Origin $origin,
        int $siteCount,
        DateTimeImmutable $time,
    ): JobId;

    /**
     * @throws DatabaseException
     */
    public function find(JobId $id): ?Job;

    /**
     * the jobs of the given ids that are kept
     *
     * @param list<JobId> $ids
     *
     * @return array<int, Job> by the value of the id, in id order
     *
     * @throws DatabaseException
     */
    public function load(array $ids): array;

    /**
     * the jobs a query of their fields (`JobFields`) keeps,
     * the id of the job ending every sort
     *
     * @return Page<Job> and how many the filter keeps where they were asked
     *                   to be counted
     *
     * @throws DatabaseException
     */
    public function page(Query $query): Page;

    /**
     * moves the job's cursor from the site the caller read,
     * none before the first claim, to the next one
     *
     * @return bool false where another step moved it first,
     *              or the job no longer runs
     *
     * @throws DatabaseException
     */
    public function claim(
        JobId $id,
        ?SiteId $previousSiteId,
        SiteId $siteId,
    ): bool;

    /**
     * @return bool whether the job was running and now is completed
     *
     * @throws DatabaseException
     */
    public function complete(JobId $id, DateTimeImmutable $time): bool;

    /**
     * @return bool whether the job was running and now is stopped
     *
     * @throws DatabaseException
     */
    public function stop(
        JobId $id,
        Stoppage $stoppage,
        DateTimeImmutable $time,
    ): bool;

    /**
     * removes the jobs with the rows of their sites (`JobSites`)
     *
     * @param list<JobId> $ids
     *
     * @throws DatabaseException
     */
    public function remove(array $ids): void;

    /**
     * the jobs a user asked for
     *
     * @return Page<Job> the oldest first
     *
     * @throws DatabaseException
     */
    public function ofUser(int $userId, Window $window): Page;

    /**
     * keeps the user's jobs as no one's: the user id becomes 0,
     * the application password goes
     *
     * @return int the jobs changed
     *
     * @throws DatabaseException
     */
    public function anonymize(int $userId): int;

    /**
     * the same in every network of the installation,
     * for a user whose account is gone from all of them
     *
     * @return int the jobs changed
     *
     * @throws DatabaseException
     */
    public function anonymizeInEveryNetwork(int $userId): int;
}
