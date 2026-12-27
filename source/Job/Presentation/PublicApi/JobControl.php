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

namespace Polunich\Mihratsiia\Core\Job\Presentation\PublicApi;

use Closure;
use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Perform;
use Polunich\Mihratsiia\Core\Job\Application\Perform\PerformStep;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Stop;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Job\Domain\JobFields;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteFields;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;

/**
 * reads, performs, stops and deletes the jobs of the core,
 * as the REST API and WP-CLI do: a job is the work an operator
 * or code asked of the sites, which the history keeps until it is deleted.
 * code starts a job through the class of the module whose kind it is.
 * a job started alone is performed here, by any process that knows its id:
 * as far as the process may go (`perform()`),
 * or one site at a time (`performStep()`)
 *
 * @api
 */
final readonly class JobControl
{
    /**
     * @param Closure(): Limits $processLimits the limits of this process
     */
    public function __construct(
        private Reader $reader,
        private Perform $perform,
        private PerformStep $performStep,
        private Stop $stop,
        private Delete $delete,
        private JobRecords $records,
        private Closure $processLimits,
    ) {}

    /**
     * the jobs the history keeps, the newest first unless sorted otherwise,
     * and how many there are
     *
     * @param bool|null $isFinished true for the jobs that finished alone,
     *                              false for those that never did,
     *                              the running and the abandoned,
     *                              null for every job
     * @param list<string> $sort the fields to sort on, `id`, `startTime`
     *                           or `finishTime`, each descending
     *                           where it starts with `-`
     * @param int $offset how many jobs to skip
     * @param int|null $limit how many jobs to read at most,
     *                        null for every job from the offset on
     *
     * @return Page<JobRecord>
     *
     * @throws InvalidArgumentException when the sort names a field
     *                                  the jobs are not sorted on,
     *                                  the offset is below 0
     *                                  or the limit below 1
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function jobs(
        ?bool $isFinished = null,
        array $sort = ['-id'],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        $filter = null === $isFinished
            ? null
            : JobFields::finished(isFinished: $isFinished);

        $jobs = $this->reader->page(new Query(
            $filter,
            QueryParser::forArguments(JobFields::all(), 'jobs')
                ->orders($sort),
            new Window($offset, $limit),
            isTotalCountRequested: true,
        ));

        UserName::prime(array_map(
            static fn(View $view): int => $view->job->origin->userId,
            $jobs->items,
        ));

        return $jobs->map($this->records->ofJob(...));
    }

    /**
     * one job, null where none has the id
     *
     * @throws InvalidArgumentException when the id breaks its rule:
     *                                  1 or more
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function job(int $jobId): ?JobRecord
    {
        $view = $this->reader->find(new JobId($jobId));

        return null === $view ? null : $this->records->ofJob($view);
    }

    /**
     * the sites a job reached and what it came to on each, in the order
     * the job claimed them unless sorted otherwise, and how many there are
     *
     * @param list<Conclusion|null>|null $conclusions the sites
     *                                                of these conclusions
     *                                                alone, null among them
     *                                                for a site
     *                                                whose first call runs;
     *                                                null for every site
     * @param list<string> $sort the fields to sort on, `id` or `conclusion`,
     *                           each descending where it starts with `-`
     * @param int $offset how many sites to skip
     * @param int|null $limit how many sites to read at most,
     *                        null for every site from the offset on
     *
     * @return Page<JobSiteRecord>
     *
     * @throws InvalidArgumentException when the id breaks its rule,
     *                                  the sort names a field the sites
     *                                  are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws NotFoundException when no job has the id
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function sites(
        int $jobId,
        ?array $conclusions = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        $id    = new JobId($jobId);
        $query = new Query(
            null === $conclusions
                ? null
                : JobSiteFields::concluded($conclusions),
            QueryParser::forArguments(JobSiteFields::all(), 'sites')
                ->orders($sort),
            new Window($offset, $limit),
            isTotalCountRequested: true,
        );

        if (! $this->reader->find($id) instanceof View) {
            throw NotFoundException::withId($id);
        }

        return $this->reader
            ->sitesOf($id, $query)
            ->map($this->records->ofSite(...));
    }

    /**
     * performs a job in this process,
     * one site after another, from where it was left:
     * to its end in a process of WP-CLI; in a web request,
     * at least one site, and until half the time of the request passed,
     * which is `max_execution_time`, or the wait of the web server
     * where that is longer or not set: the seconds `wp-config.php` sets
     * as `MIHRATSIIA_WEB_SERVER_TIMEOUT_SECONDS`, or else 60,
     * as web servers end a request then by default.
     * a job that is running after has sites left:
     * this process or any other performs it on by another call,
     * as each run of a cron event does.
     * a job left alone keeps its place, whatever process performed it before.
     * each site is called once, in the order of their ids;
     * then those whose work was not done are called again,
     * each until it is, as long as its calls move that work on.
     * a job that already ended is handed back as it ended
     *
     * @param (callable(StepRecord): void)|null $ended told of each step
     *                                                 as it ends
     *
     * @return JobRecord the job as its last step left it
     *
     * @throws InvalidArgumentException when the id breaks its rule
     * @throws NotFoundException when no job has the id
     * @throws PerformedElsewhereException when another process
     *                                     performs the job,
     *                                     or a step of it is under way in one
     * @throws Explained what the work of the job's kind explains,
     *                   as an extension registered wrongly,
     *                   which stopped the job
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener of the core's actions
     *                                 threw, which stopped the job
     */
    public function perform(int $jobId, ?callable $ended = null): JobRecord
    {
        $job = ($this->perform)(
            new JobId($jobId),
            ($this->processLimits)(),
            fn(Step $step) => $this->tell($ended, $step),
        );

        return $this->records->ofJob($this->reader->view($job));
    }

    /**
     * performs one step of a job: serves its next site
     * within the time this process has, as a step asked of the REST API does.
     * the caller takes the job on step by step, as many at a time
     * as the job tells in `concurrency`, each in a process of its own.
     * a site no process served is told in the reason and the job goes on;
     * another process holding the lock stops the job, and so does a failure
     * of the process that serves the site, whichever it is
     *
     * @throws InvalidArgumentException when the id breaks its rule
     * @throws NotFoundException when no job has the id
     * @throws PerformedElsewhereException when another process performs
     *                                     the job, or as many steps of it
     *                                     as it serves at a time
     *                                     are under way
     * @throws Explained what the work of the job's kind explains,
     *                   as an extension registered wrongly,
     *                   which stopped the job
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException when a listener of the core's actions
     *                                 threw, which stopped the job
     */
    public function performStep(int $jobId): StepRecord
    {
        return $this->ofStep(($this->performStep)(
            new JobId($jobId),
            ($this->processLimits)(),
        ));
    }

    /**
     * stops a running job: no step of it starts any longer,
     * and the process that performs it ends it after the step under way.
     * a job that is not running stays as it is
     *
     * @return JobRecord the job as it stands after
     *
     * @throws InvalidArgumentException when the id breaks its rule
     * @throws NotFoundException when no job has the id
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    public function stop(int $jobId): JobRecord
    {
        $id = new JobId($jobId);

        ($this->stop)($id);

        // the job may have been deleted since it stopped
        $view = $this->reader->find($id);

        if (null === $view) {
            throw NotFoundException::withId($id);
        }

        return $this->records->ofJob($view);
    }

    /**
     * deletes jobs, all of them or none, with the sites each reached
     * and what every module keeps of it, as the runs it asked for.
     * a job stays while a step of it may still write:
     * while a process performs it,
     * and for a while after its latest activity;
     * and while a module still needs what it keeps of the job
     *
     * @param list<int> $jobIds a job named twice goes once
     * @param int $lockWaitSeconds how long to wait
     *                             for another process to let go of the lock
     *
     * @return list<int> the jobs deleted, each once, in the order first named
     *
     * @throws InvalidArgumentException when an id breaks its rule,
     *                                  or the wait is negative
     * @throws DeletionRefusedException where a job of them stays,
     *                                  and so does every other; its reasons
     *                                  tell every reason one stays
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws LogicException when a module took the lock as it removed
     *                        its rows of the jobs, which none may
     */
    public function delete(array $jobIds, int $lockWaitSeconds = 0): array
    {
        return array_map(
            static fn(JobId $jobId): int => $jobId->value,
            ($this->delete)(
                array_map(
                    static fn(int $jobId): JobId => new JobId($jobId),
                    $jobIds,
                ),
                new Limits($lockWaitSeconds),
            ),
        );
    }

    /**
     * tells of a step that ended whoever asked to be told
     *
     * @param (callable(StepRecord): void)|null $ended
     *
     * @throws LockUnavailableException
     */
    private function tell(?callable $ended, Step $step): void
    {
        if (null !== $ended) {
            $ended($this->ofStep($step));
        }
    }

    /**
     * @throws LockUnavailableException
     */
    private function ofStep(Step $step): StepRecord
    {
        return $this->records->ofStep($step, $this->reader->view($step->job));
    }
}
