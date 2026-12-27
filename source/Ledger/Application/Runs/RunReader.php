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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Runs;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the runs of the history, what each migration came to in them
 * and what those of a job came to together,
 * each run as its own lock tells it (`Run::seenWithLock()`)
 *
 * @internal
 */
final readonly class RunReader
{
    public function __construct(
        private Runs $runs,
        private Outcomes $outcomes,
        private Lock $networkLock,
    ) {}

    /**
     * the runs a query of their fields (`RunFields`) keeps,
     * of one job or one site where they are named,
     * the locks of the running ones asked about at once
     *
     * @return Page<Run>
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function page(?JobId $jobId, ?SiteId $siteId, Query $query): Page
    {
        $page    = $this->runs->page($jobId, $siteId, $query);
        $holders = $this->holdersOf($page->items);

        return $page->map(
            static fn(Run $run): Run => self::seen($run, $holders),
        );
    }

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function find(RunId $id): ?Run
    {
        $run = $this->runs->find($id);

        if (null === $run) {
            return null;
        }

        return self::seen($run, $this->holdersOf([$run]));
    }

    /**
     * the run that holds the lock of the network, null where none does.
     * runs of a network execute one at a time under that lock,
     * so only its latest can be running,
     * and only while its own lock is held
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function holdingTheLock(): ?Run
    {
        $latest = $this->runs->latestId();
        $run    = null === $latest ? null : $this->find($latest);

        return RunState::Running === $run?->state ? $run : null;
    }

    /**
     * the runs one user asked for, a window at a time,
     * for an export of their personal data
     *
     * @return Page<Run> oldest first
     *
     * @throws DatabaseException
     */
    public function ofUser(int $userId, Window $window): Page
    {
        if (0 === $userId) {
            return new Page([], null, isLast: true);
        }

        return $this->runs->ofUser($userId, $window);
    }

    /**
     * what the finished runs of each job named came to, summed over its sites;
     * a job none of whose runs finished, a check among them, has none
     *
     * @param list<JobId> $jobIds
     *
     * @return array<int, RunCounts> by job id
     *
     * @throws DatabaseException
     */
    public function countsOfJobs(array $jobIds): array
    {
        return $this->runs->countsOfJobs($jobIds);
    }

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
    public function countsOfJobSites(array $jobSites): array
    {
        return $this->runs->countsOfJobSites($jobSites);
    }

    /**
     * what each migration came to in the run, numbered in the order they ended.
     * a run holds as many as the migrations it reached, so a window
     * is cut from all of them
     *
     * @return Page<NumberedRecord<RunOutcome>>
     *
     * @throws DatabaseException
     */
    public function outcomesOf(RunId $runId, Query $query): Page
    {
        return NumberedRecord::listOf($this->outcomes->of($runId))
            ->find($query);
    }

    /**
     * the holder of the lock of each run of them recorded running,
     * by the purpose of the lock; no other run can read abandoned,
     * so the lock of none other is asked about
     *
     * @param list<Run> $runs
     *
     * @return array<string, int|null>
     *
     * @throws LockUnavailableException
     */
    private function holdersOf(array $runs): array
    {
        return $this->networkLock->holdersOf(
            Area::NAMESPACE_NAME,
            array_map(
                static fn(Run $run): string => $run->id->lockPurpose(),
                array_values(
                    array_filter(
                        $runs,
                        static fn(Run $run): bool
                            => RunState::Running === $run->state,
                    ),
                ),
            ),
        );
    }

    /**
     * the run as its own lock tells it
     *
     * @param array<string, int|null> $holders those `holdersOf()` gave
     */
    private static function seen(Run $run, array $holders): Run
    {
        return $run->seenWithLock(
            isHeld: null !== ($holders[$run->id->lockPurpose()] ?? null),
        );
    }
}
