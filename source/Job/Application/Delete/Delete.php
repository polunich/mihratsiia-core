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

namespace Polunich\Mihratsiia\Core\Job\Application\Delete;

use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Perform\IsBeingPerformed;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusals;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\JobsDeleting;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\LockHolders;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * deletes jobs, all of them or none, with what every module keeps of them;
 * no job goes but by this.
 * it holds the lock of the network, which every run of it holds as it executes,
 * so what it reads to refuse a job stays as it is until the jobs go.
 * a job stays where no job has its id; where a step
 * of it may still write rows naming it once it is gone (`IsBeingPerformed`);
 * and where a module keeps rows that name it (`DeletionRefusals`).
 * every reason is told, and none of the jobs goes.
 * then each module removes its rows of the jobs (`JobsDeleting`),
 * and the jobs go with their sites, at once.
 * a process stopped between leaves jobs that a second deletion removes,
 * never a row naming a job removed
 *
 * @internal
 */
final readonly class Delete
{
    public function __construct(
        private Jobs $jobs,
        private IsBeingPerformed $isBeingPerformed,
        private DeletionRefusals $refusals,
        private LockHolders $lockHolders,
        private Lock $networkLock,
        private IntegrationEventBus $events,
    ) {}

    /**
     * @param list<JobId> $jobIds a job named twice goes once
     * @param Limits $limits how long to wait for another process
     *                       to let go of the lock
     *
     * @return list<JobId> the jobs deleted, each once,
     *                     in the order first named
     *
     * @throws DeletionRefusedException where a job of them stays,
     *                                  and so does every other
     * @throws LockHeldException when another process holds the lock
     *                           past the wait; its reason names who,
     *                           where a module that takes the lock knows
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws LogicException when a module took the lock as it removed
     *                        its rows of the jobs, which none may
     */
    public function __invoke(array $jobIds, Limits $limits): array
    {
        $byId = [];

        foreach ($jobIds as $jobId) {
            $byId[$jobId->value] ??= $jobId;
        }

        $unique = array_values($byId);

        if ([] === $unique) {
            return [];
        }

        try {
            $held = $this->networkLock->take($limits->lockWaitSeconds);
        } catch (LockHeldException $exception) {
            $holder = $this->lockHolders->holderOf($exception->reason);

            if (null === $holder) {
                throw $exception;
            }

            throw new LockHeldException($holder, previous: $exception);
        }

        $held->run(fn() => $this->deleteHolding($unique));

        return $unique;
    }

    /**
     * @param non-empty-list<JobId> $jobIds
     *
     * @throws DeletionRefusedException
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws LogicException
     */
    private function deleteHolding(array $jobIds): void
    {
        $reasons = $this->refusalsOf($jobIds);

        if ([] !== $reasons) {
            throw DeletionRefusedException::withReasons($reasons);
        }

        try {
            $this->events->publish(new JobsDeleting($jobIds));
        } catch (LockHeldException|LockUnavailableException $exception) {
            throw new LogicException(
                'a module took the lock as it removed its rows of the jobs deleted, which none may',
                0,
                $exception,
            );
        }

        $this->jobs->remove($jobIds);
    }

    /**
     * every reason a job of them stays, those of each job together,
     * the jobs in the order they were named. the jobs are read,
     * and their locks asked about, at once
     *
     * @param non-empty-list<JobId> $jobIds
     *
     * @return list<Reason>
     *
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function refusalsOf(array $jobIds): array
    {
        $jobs        = $this->jobs->load($jobIds);
        $isPerformed = $this->isBeingPerformed->ofEach(array_values($jobs));
        $byJob       = [];
        $kept        = [];

        foreach ($jobIds as $jobId) {
            $byJob[$jobId->value] = [];

            if (! isset($jobs[$jobId->value])) {
                $byJob[$jobId->value][] = NotFoundException::withId($jobId)
                    ->reason;

                continue;
            }

            $kept[] = $jobId;

            if ($isPerformed[$jobId->value]) {
                $byJob[$jobId->value][] = new Reason(
                    DeletionRefusedException::UNDER_WAY,
                    [
                        'job'     => $jobId->value,
                        'seconds' => Policy::SILENCE_SECONDS,
                    ],
                );
            }
        }

        if ([] !== $kept) {
            foreach ($this->refusals->of($kept) as $reason) {
                $byJob[$reason->number('job')][] = $reason;
            }
        }

        return array_merge(...$byJob);
    }
}
