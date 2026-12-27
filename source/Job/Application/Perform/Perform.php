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

namespace Polunich\Mihratsiia\Core\Job\Application\Perform;

use Closure;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSites;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * performs a job in this process,
 * one site after another, as far as the limits of the process allow:
 * to its end where they set no time limit, else until that time passed,
 * which leaves the job running with the sites left to it,
 * and any process performs it on from there.
 * the process holds the lock of the job all along (`Locks`),
 * so no other steps or performs the job meanwhile
 *
 * @internal
 */
final readonly class Perform
{
    public function __construct(
        private Jobs $jobs,
        private JobSites $sites,
        private ServeNextSite $serveNextSite,
        private Locks $locks,
        private ClockInterface $clock,
        private MonotonicClock $monotonicClock,
    ) {}

    /**
     * @param Limits $limits the limits of this process: each call
     *                       is narrowed to what is left of their time
     * @param Closure(Step): void $ended told of each step as it ends
     *
     * @param-immediately-invoked-callable $ended
     *
     * @return Job the job as its last step left it,
     *             as it is where it no longer runs;
     *             running where sites are left to it
     *
     * @throws NotFoundException
     * @throws PerformedElsewhereException when another process
     *                                     performs the job,
     *                                     or a step of it is under way in one
     * @throws Explained what the work of the job's kind explains,
     *                   which failed a site
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    public function __invoke(
        JobId $jobId,
        Limits $limits,
        Closure $ended,
    ): Job {
        $job = $this->jobs->find($jobId);

        if (null === $job) {
            throw NotFoundException::withId($jobId);
        }

        if (State::Running !== $job->state) {
            return $job;
        }

        try {
            $held = $this->locks->of($jobId)->take();
        } catch (LockHeldException $exception) {
            throw PerformedElsewhereException::forJob($jobId, $exception);
        }

        return $held->run(
            fn(): Job => $this->performHolding($jobId, $limits, $ended),
        );
    }

    /**
     * @param Closure(Step): void $ended
     *
     * @param-immediately-invoked-callable $ended
     *
     * @throws NotFoundException
     * @throws PerformedElsewhereException
     * @throws Explained
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function performHolding(
        JobId $jobId,
        Limits $limits,
        Closure $ended,
    ): Job {
        $silenceStart = Policy::silenceStartTime($this->clock->now());

        // a step asked for by itself holds no lock of the job
        if ($this->sites->callUnderWayCount($jobId, $silenceStart) > 0) {
            throw PerformedElsewhereException::forStepUnderWay($jobId);
        }

        $deadline = Deadline::after(
            $this->monotonicClock,
            $limits->timeLimitSeconds,
        );
        $remainingSeconds = $limits->timeLimitSeconds;

        do {
            $step = ($this->serveNextSite)(
                $jobId,
                new Limits($limits->lockWaitSeconds, $remainingSeconds),
            );

            $ended($step);

            $remainingSeconds = $deadline->remainingSeconds();
        } while (
            $step->hasSitesLeft
            // a call of the last site is under way elsewhere, as a process
            // that lost its connection lost the lock of the job with it
            && null !== $step->siteId
            && 0.0 !== $remainingSeconds
        );

        return $step->job;
    }
}
