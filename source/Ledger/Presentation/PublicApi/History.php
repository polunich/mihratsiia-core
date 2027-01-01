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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\NotFoundException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;

/**
 * reads the history of the runs for code outside the core, as the REST API
 * and WP-CLI do: the runs of every site, of one site or of one job,
 * and what each migration came to in a run. a run goes with its job,
 * which `JobControl` deletes
 *
 * @api
 */
final readonly class History
{
    public function __construct(
        private RunReader $reader,
    ) {}

    /**
     * the runs the history keeps, the latest first unless sorted otherwise,
     * and how many there are
     *
     * @param int|null $jobId the runs of this job alone, null for every job
     * @param int|null $siteId the runs a process of this site executed alone,
     *                         null for every site
     * @param list<Conclusion|null>|null $conclusions the runs
     *                                                of these conclusions
     *                                                alone, null among them
     *                                                for a run
     *                                                that did not finish;
     *                                                null for every run
     * @param list<string> $sort the fields to sort on, `id` alone,
     *                           each descending where it starts with `-`
     * @param int $offset how many runs to skip
     * @param int|null $limit how many runs to read at most,
     *                        null for every run from the offset on
     *
     * @return Page<RunRecord>
     *
     * @throws InvalidArgumentException when an id breaks its rule:
     *                                  1 or more; the sort names a field
     *                                  the runs are not sorted on,
     *                                  the offset is below 0
     *                                  or the limit below 1
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function runs(
        ?int $jobId = null,
        ?int $siteId = null,
        ?array $conclusions = null,
        array $sort = ['-id'],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        $runs = $this->reader->page(
            null === $jobId ? null : new JobId($jobId),
            null === $siteId ? null : new SiteId($siteId),
            new Query(
                null === $conclusions
                    ? null
                    : RunFields::concluded($conclusions),
                QueryParser::forArguments(RunFields::all(), 'runs')
                    ->orders($sort),
                new Window($offset, $limit),
                isTotalCountRequested: true,
            ),
        );

        UserName::prime(array_map(
            static fn(Run $run): int => $run->origin->userId,
            $runs->items,
        ));

        return $runs->map(self::record(...));
    }

    /**
     * one run, null where none has the id
     *
     * @throws InvalidArgumentException when the id breaks its rule:
     *                                  1 or more
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function run(int $runId): ?RunRecord
    {
        $run = $this->reader->find(new RunId($runId));

        return null === $run ? null : self::record($run);
    }

    /**
     * what each migration came to in a run,
     * in the order they ended unless sorted otherwise, and how many there are
     *
     * @param list<string> $sort the fields to sort on, `id` alone,
     *                           each descending where it starts with `-`
     * @param int $offset how many outcomes to skip
     * @param int|null $limit how many outcomes to read at most,
     *                        null for every outcome from the offset on
     *
     * @return Page<OutcomeRecord>
     *
     * @throws InvalidArgumentException when the id breaks its rule,
     *                                  the sort names a field the outcomes
     *                                  are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws NotFoundException when no run has the id
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function outcomes(
        int $runId,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        $id    = new RunId($runId);
        $query = new Query(
            order: QueryParser::forArguments(
                NumberedRecord::fields(),
                'outcomes',
            )->orders($sort),
            window: new Window($offset, $limit),
            isTotalCountRequested: true,
        );

        if (! $this->reader->find($id) instanceof Run) {
            throw NotFoundException::withId($id);
        }

        return $this->reader->outcomesOf($id, $query)->map(
            static fn(NumberedRecord $outcome): OutcomeRecord
                => self::outcomeRecord($outcome->record),
        );
    }

    /**
     * what the runs of each job named came to, summed over its sites,
     * by job id, as the REST API and WP-CLI tell it beside the job;
     * a job none of whose runs finished has none, nor has a check,
     * which makes no run
     *
     * @param list<int> $jobIds
     *
     * @return array<int, RunCounts>
     *
     * @throws InvalidArgumentException when an id breaks its rule: 1 or more
     * @throws DatabaseException
     */
    public function jobCounts(array $jobIds): array
    {
        return $this->reader->countsOfJobs(
            array_map(static fn(int $id): JobId => new JobId($id), $jobIds),
        );
    }

    /**
     * what the runs of a job came to on each site named, by site id;
     * a site where none of them finished has none
     *
     * @param list<int> $siteIds
     *
     * @return array<int, RunCounts>
     *
     * @throws InvalidArgumentException when an id breaks its rule
     *                                  (`SiteId`): 1 or more
     * @throws DatabaseException
     */
    public function jobSiteCounts(int $jobId, array $siteIds): array
    {
        $job = new JobId($jobId);

        return $this->reader->countsOfJobSites(
            array_map(
                static fn(int $siteId): array => [$job, new SiteId($siteId)],
                $siteIds,
            ),
        )[$jobId] ?? [];
    }

    private static function record(Run $run): RunRecord
    {
        return new RunRecord(
            $run->id->value,
            $run->kind,
            $run->networkId->value,
            $run->siteId->value,
            $run->jobId->value,
            $run->undoneRunId?->value,
            $run->origin->entryPoint,
            $run->origin->trigger,
            $run->origin->userId,
            UserName::of($run->origin->userId),
            $run->state,
            $run->counts?->conclusion(),
            $run->counts?->changedCount,
            $run->counts?->failedCount,
            $run->counts?->refusalCount,
            isComplete: $run->isComplete,
            refusals: $run->refusals,
            startTime: $run->startTime,
            finishTime: $run->finishTime,
        );
    }

    private static function outcomeRecord(RunOutcome $outcome): OutcomeRecord
    {
        return new OutcomeRecord(
            $outcome->runId->value,
            $outcome->migrationId,
            $outcome->target,
            $outcome->targetCount,
            $outcome->result,
            $outcome->durationMilliseconds,
            $outcome->error,
            $outcome->messages,
        );
    }
}
