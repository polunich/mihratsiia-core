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

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusals;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * why jobs must stay for the runs of them the history keeps,
 * which go with their jobs:
 * where a run of a job is one the history must keep, the job stays.
 * a row of the ledger names the last run to write its migration,
 * a rollback names the run it undid, and the next run takes its id
 * after the latest (`RunHistory`), so a run named by a row,
 * one undone by a rollback of a job that stays, and the latest stay
 *
 * @internal
 */
final readonly class RunDeletionRefusals implements DeletionRefusals
{
    /**
     * rows of the ledger name runs of the job
     * as the last to write their migration:
     * the `job`, and `runCount`, how many of its runs they name
     */
    public const string NAMED = Area::NAMESPACE_NAME . '/job runs named';

    /**
     * a rollback of a job not deleted with it undid runs of the job:
     * the `job`, the `undoingJob`, the job of the rollback, and `runCount`,
     * how many runs of the job it undid
     */
    public const string UNDONE = Area::NAMESPACE_NAME . '/job runs undone';

    /**
     * a run of the job is the latest, whose id the next run follows:
     * the `job` and the `run`
     */
    public const string LATEST = Area::NAMESPACE_NAME . '/job run latest';

    public function __construct(
        private Runs $runs,
    ) {}

    #[Override]
    public function of(array $jobIds): array
    {
        $reasons = [];

        foreach ($this->runs->namedRunsPerJob($jobIds) as $jobId => $count) {
            $reasons[] = new Reason(
                self::NAMED,
                ['job' => $jobId, 'runCount' => $count],
            );
        }

        foreach ($this->runs->undoneRunsPerJob($jobIds) as $undone) {
            $reasons[] = new Reason(self::UNDONE, [
                'job'        => $undone['jobId']->value,
                'undoingJob' => $undone['undoingJobId']->value,
                'runCount'   => $undone['runCount'],
            ]);
        }

        $latest = $this->latestOf($jobIds);

        if (null !== $latest) {
            $reasons[] = $latest;
        }

        return $reasons;
    }

    /**
     * @param non-empty-list<JobId> $jobIds
     *
     * @throws DatabaseException
     */
    private function latestOf(array $jobIds): ?Reason
    {
        $id = $this->runs->highestId();

        if (null === $id) {
            return null;
        }

        $run = $this->runs->find($id);

        if (
            null === $run
            || ! in_array($run->jobId->value, self::values($jobIds), true)
        ) {
            return null;
        }

        return new Reason(
            self::LATEST,
            ['job' => $run->jobId->value, 'run' => $run->id->value],
        );
    }

    /**
     * @param list<JobId> $jobIds
     *
     * @return list<int>
     */
    private static function values(array $jobIds): array
    {
        return array_map(
            static fn(JobId $jobId): int => $jobId->value,
            $jobIds,
        );
    }
}
