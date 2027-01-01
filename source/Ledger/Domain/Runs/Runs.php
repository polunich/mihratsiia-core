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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * every run as the process that executed it recorded it,
 * kept until its job is deleted.
 * an id is taken once and never given again:
 * a deletion of jobs keeps the latest run.
 * a process reads the runs of its own network,
 * and that of the main one those of the networks that are gone too,
 * which no process of theirs reads;
 * the calls that name jobs take those the caller read as its own
 */
interface Runs
{
    /**
     * the refusals of a run past what the history keeps of them: `count`;
     * the history keeps the first ones and this one in place of the rest
     */
    public const string REFUSALS_LEFT_OUT = Area::NAMESPACE_NAME
        . '/refusals left out';

    /**
     * the highest id a run of any network took, null while none did
     *
     * @throws DatabaseException
     */
    public function highestId(): ?RunId;

    /**
     * the id of the latest run of the network of the process itself,
     * null while it recorded none
     *
     * @throws DatabaseException
     */
    public function latestId(): ?RunId;

    /**
     * the latest migrate run that applied a migration of one of the extensions,
     * null where none did: a row of the ledger names the run
     * until a rollback undid it whole (`Entry::$applyingRunId`);
     * a migration whose name starts with the excluded prefix does not count
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @throws DatabaseException
     */
    public function lastApplyingId(
        array $extensionIds,
        string $excludedPrefix,
    ): ?RunId;

    /**
     * the migrate run that the latest rollback of the job in a process
     * of the site undid, null where the job rolled back nothing there
     *
     * @throws DatabaseException
     */
    public function undoneId(JobId $jobId, SiteId $siteId): ?RunId;

    /**
     * keeps the run as it holds it, in place of the one of its id
     *
     * @throws DatabaseException
     */
    public function save(Run $run): void;

    /**
     * @throws DatabaseException
     */
    public function find(RunId $id): ?Run;

    /**
     * the runs a query of their fields (`RunFields`) keeps, of one job
     * or one site where they are named, the id of the run ending every sort
     *
     * @return Page<Run> and how many the filter keeps where they were asked
     *                   to be counted
     *
     * @throws DatabaseException
     */
    public function page(?JobId $jobId, ?SiteId $siteId, Query $query): Page;

    /**
     * @return Page<Run> the oldest first
     *
     * @throws DatabaseException
     */
    public function ofUser(int $userId, Window $window): Page;

    /**
     * what the finished runs of each job named came to, summed over its sites;
     * a job none of whose runs finished has none
     *
     * @param list<JobId> $jobIds
     *
     * @return array<int, RunCounts> by job id
     *
     * @throws DatabaseException
     */
    public function countsOfJobs(array $jobIds): array;

    /**
     * what the finished runs of a job came to on each site of it named;
     * a site no run of the job finished on has none
     *
     * @param list<array{JobId, SiteId}> $jobSites
     *
     * @return array<int, array<int, RunCounts>> by job id, then by site id
     *
     * @throws DatabaseException
     */
    public function countsOfJobSites(array $jobSites): array;

    /**
     * how many runs of each job a row of the ledger names, as the run
     * of the last attempt or as the one that applied its migration
     * (`Entry::$runId`, `Entry::$applyingRunId`)
     *
     * @param list<JobId> $jobIds
     *
     * @return array<int, int> by job id, at least one each; none for a job
     *                         whose runs no row names
     *
     * @throws DatabaseException
     */
    public function namedRunsPerJob(array $jobIds): array;

    /**
     * how many runs of each job a rollback of a job outside them undid
     * (`Run::$undoneRunId`), by the job of the rollback
     *
     * @param list<JobId> $jobIds
     *
     * @return list<array{
     *     jobId: JobId,
     *     undoingJobId: JobId,
     *     runCount: int,
     * }> by job id, then by the id of the job of the rollback;
     *    the count is at least one
     *
     * @throws DatabaseException
     */
    public function undoneRunsPerJob(array $jobIds): array;

    /**
     * removes the runs of the jobs with their outcomes (`Outcomes`),
     * as the jobs go
     *
     * @param list<JobId> $jobIds
     *
     * @throws DatabaseException
     */
    public function removeOfJobs(array $jobIds): void;

    /**
     * keeps the user's runs as no one's: the user id becomes 0,
     * the application password goes
     *
     * @return int the runs changed
     *
     * @throws DatabaseException
     */
    public function anonymize(int $userId): int;

    /**
     * the same for the runs of every network, once the account is gone
     *
     * @return int the runs changed
     *
     * @throws DatabaseException
     */
    public function anonymizeInEveryNetwork(int $userId): int;
}
