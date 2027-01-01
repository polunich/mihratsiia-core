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

use DateTimeImmutable;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Application\Kinds;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\LockHolders;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSites;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\ExplainedStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\FailureStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\LockHeldStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\NetworkGoneStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\Stoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Site\Application\Serve;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * serves the next site of a job, the work of every step of it, asked
 * for by itself (`PerformStep`) or taken as the job is performed (`Perform`):
 * it takes the next site that is free, serves the call on it (`Serve`),
 * saves what the site came to, and completes the job once no site is left:
 *
 * - a step takes its site holding the lock of the job (`Locks`),
 *   so none takes one while another process performs the job,
 *   which holds that lock all along
 * - each site is called once before any is called again,
 *   so one of long work holds up no other; then those whose work is not done
 *   go on in the order of their ids, each to its end
 * - a claim moves the job's cursor from the site the step read to the next
 *   in one write that names both, so two steps at a time never take
 *   one site; a step that lost the race claims again
 * - another process holding the lock stops the job,
 *   since every other site would meet it too;
 *   the reason names who holds it where a module
 *   that takes the lock knows (`LockHolders`)
 * - a job of a network that is gone stops, serving no site:
 *   a process serves the sites of its own network alone
 * - a site no process served is unreached, and the job goes on
 * - an answer whose work is not done,
 *   as the kind of the job reads it (`Kinds`),
 *   leaves its site waiting to be called again where the call moved
 *   the work on and the job calls its sites again, incomplete otherwise;
 *   so is a site whose call began longer ago than a call may last
 *   and never ended
 * - an answer that gives a reason to stop ends its site
 *   and stops the job, the other sites left as they are
 * - any other failure of the call leaves the site failed,
 *   stops the job, and is thrown on,
 *   whichever process served the site:
 *   one of another site fails as that process threw (`Processes`)
 *
 * @internal
 */
final readonly class ServeNextSite
{
    /**
     * how long a step waits for the lock of the job to take its site,
     * the shortest wait the lock knows above none: another step holds it
     * for a few queries, so whoever holds it longer performs the job
     */
    private const int TAKING_WAIT_SECONDS = 1;

    public function __construct(
        private Jobs $jobs,
        private JobSites $sites,
        private Kinds $kinds,
        private LockHolders $lockHolders,
        private SiteDirectory $siteDirectory,
        private Networks $networks,
        private Serve $serveOnSite,
        private Locks $locks,
        private UnitOfWork $unitOfWork,
        private ClockInterface $clock,
    ) {}

    /**
     * @param Limits $budget the limits of the step,
     *                       which its call is narrowed to
     *
     * @throws NotFoundException
     * @throws PerformedElsewhereException when another process performs
     *                                     the job, or as many steps of it
     *                                     as its kind serves at a time
     *                                     are under way
     * @throws Explained what the work of the job's kind explains,
     *                   which failed the site
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    public function __invoke(JobId $jobId, Limits $budget): Step
    {
        $job = $this->job($jobId);

        if (State::Running !== $job->state) {
            return new Step($job, hasSitesLeft: false);
        }

        if (! $this->networks->servedId()->equals($job->networkId)) {
            return $this->stopOnGoneNetwork($jobId);
        }

        $site = $this->takenSite($job);

        if (null === $site) {
            return $this->settle($jobId);
        }

        try {
            $answer = $this->serve($job, $site, $budget);
        } catch (LockHeldException $exception) {
            return $this->stopOnHeldLock($job, $site, $exception);
        } catch (UnreachedException $exception) {
            $site = $site->unreached($exception->reason, $this->clock->now());

            $this->sites->save($site);

            return $this->settle($jobId, $site, null, $exception->reason);
        }

        $read = $this->kinds->answered($job->kind(), $answer);
        $now  = $this->clock->now();
        $site = $site->answered(
            $read,
            callsSitesAgain: $job->parameters->callsSitesAgain,
            time: $now,
        );

        if (null !== $read->stopReason) {
            return $this->stopAt(
                $job,
                $site,
                new FailureStoppage($read->stopReason),
                $now,
                $answer,
            );
        }

        $this->sites->save($site);

        return $this->settle($jobId, $site, $answer, $site->reason);
    }

    /**
     * the site this step serves, its call begun; null where none is free
     *
     * @throws PerformedElsewhereException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws NotFoundException
     */
    private function takenSite(Job $job): ?JobSite
    {
        try {
            $held = $this->locks
                ->of($job->id)
                ->take(self::TAKING_WAIT_SECONDS);
        } catch (LockHeldException $exception) {
            throw PerformedElsewhereException::forJob($job->id, $exception);
        }

        return $held->run(fn(): ?JobSite => $this->takenSiteHolding($job));
    }

    /**
     * two clients may step one job, neither aware of the other:
     * a step past as many as the kind serves at a time would meet the lock
     * the work of the others holds, which stops the job
     *
     * @throws PerformedElsewhereException
     * @throws DatabaseException
     * @throws NotFoundException
     */
    private function takenSiteHolding(Job $job): ?JobSite
    {
        $underWayCount = $this->sites->callUnderWayCount(
            $job->id,
            Policy::silenceStartTime($this->clock->now()),
        );

        if ($underWayCount >= $this->kinds->concurrency($job->kind())) {
            throw PerformedElsewhereException::forStepUnderWay($job->id);
        }

        return $this->siteBegun($job) ?? $this->siteCalledAgain($job);
    }

    /**
     * the next site the job did not reach yet, its first call begun;
     * null where it reached them all
     *
     * @throws DatabaseException
     * @throws NotFoundException
     */
    private function siteBegun(Job $job): ?JobSite
    {
        $siteId = $this->claim($job);

        if (null === $siteId) {
            return null;
        }

        $site = JobSite::begun($job->id, $siteId, $this->clock->now());

        $this->sites->save($site);

        return $site;
    }

    /**
     * the first site that waits to be called again, its next call begun;
     * null where none waits, or the job was stopped since the step read it,
     * which a step that finds no site to claim did not learn yet
     *
     * @throws DatabaseException
     * @throws NotFoundException
     */
    private function siteCalledAgain(Job $job): ?JobSite
    {
        if (State::Running !== $this->job($job->id)->state) {
            return null;
        }

        do {
            $called = $this->sites
                ->firstWaiting($job->id)
                ?->calledAgain($this->clock->now());
        } while (null !== $called && ! $this->sites->callAgain($called));

        return $called;
    }

    /**
     * @throws NotFoundException
     * @throws DatabaseException
     */
    private function job(JobId $jobId): Job
    {
        $job = $this->jobs->find($jobId);

        if (null === $job) {
            throw NotFoundException::withId($jobId);
        }

        return $job;
    }

    /**
     * @throws DatabaseException
     * @throws NotFoundException
     */
    private function claim(Job $job): ?SiteId
    {
        $claimed = $job->claimedSiteId;

        while (true) {
            $next = $this->siteDirectory->nextAfter(
                $claimed,
                SiteFields::covered($job->parameters->siteFilter),
            );

            if (
                null === $next
                || $this->jobs->claim($job->id, $claimed, $next)
            ) {
                return $next;
            }

            $current = $this->job($job->id);

            if (State::Running !== $current->state) {
                return null;
            }

            $claimed = $current->claimedSiteId;
        }
    }

    /**
     * @throws DatabaseException
     * @throws NotFoundException
     */
    private function stopOnGoneNetwork(JobId $jobId): Step
    {
        $this->jobs->stop(
            $jobId,
            new NetworkGoneStoppage(),
            $this->clock->now(),
        );

        return new Step($this->job($jobId), hasSitesLeft: false);
    }

    /**
     * the site, which the lock kept from being served,
     * is unreached and the job stopped, both or neither, with the reason:
     * who holds the lock, where a module knows (`LockHolders`)
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws NotFoundException
     */
    private function stopOnHeldLock(
        Job $job,
        JobSite $site,
        LockHeldException $exception,
    ): Step {
        $reason = $this->holderOf($exception);
        $now    = $this->clock->now();

        return $this->stopAt(
            $job,
            $site->unreached($reason, $now),
            new LockHeldStoppage($reason),
            $now,
        );
    }

    /**
     * ends the site and stops the job, both or neither, and gives the step,
     * whose reason is the one that stopped the job
     *
     * @param JobSite $site the site as the step ended it
     * @param object|null $answer what the site's process answered,
     *                            null where none did
     *
     * @throws DatabaseException
     * @throws NotFoundException
     */
    private function stopAt(
        Job $job,
        JobSite $site,
        ExplainedStoppage $stoppage,
        DateTimeImmutable $time,
        ?object $answer = null,
    ): Step {
        $this->unitOfWork->run(
            fn() => $this->stop($job, $site, $stoppage, $time),
        );

        return new Step(
            $this->job($job->id),
            hasSitesLeft: false,
            siteId: $site->id,
            siteState: $site->state,
            siteConclusion: $site->conclusion,
            answer: $answer,
            reason: $stoppage->reason,
        );
    }

    /**
     * the reason of the held lock, naming who holds it where a module
     * that takes the lock knows
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function holderOf(LockHeldException $exception): Reason
    {
        return $this->lockHolders->holderOf($exception->reason)
            ?? $exception->reason;
    }

    /**
     * serves the call of the job on the site, in this process or in a process
     * of the site; a failure other than the two a step comes to,
     * another process holding the lock and a site no process served, fails
     * the site first. the failures a call declares are caught by their types,
     * so the analysis of checked exceptions checks what this declares; anything
     * else is a defect of the work, thrown on as a logic exception. a declared
     * type left out of the middle catch would be taken for a defect unseen,
     * which the tests of each declared failure catch
     *
     * @return object what the site's process answered the call
     *                of the job's kind
     *
     * @throws Explained
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     * @throws LogicException when the work failed otherwise
     *                        than its call declares
     */
    private function serve(Job $job, JobSite $site, Limits $budget): object
    {
        try {
            return ($this->serveOnSite)(
                $site->id,
                $job->parameters->call(
                    $site->id,
                    $job->origin,
                    $job->id,
                    $budget,
                ),
            );
        } catch (LockHeldException|UnreachedException $exception) {
            throw $exception;
        } catch (
            Explained
            |ListenerFailedException
            |LockUnavailableException
            |DatabaseException $exception
        ) {
            $this->fail($job, $site, $exception);

            throw $exception;
        } catch (Throwable $exception) {
            $this->fail($job, $site, $exception);

            throw new LogicException(
                sprintf(
                    'job %d failed on site %d otherwise than its call declares: %s',
                    $job->id->value,
                    $site->id->value,
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }
    }

    /**
     * ends the site failed and stops the job, both or neither;
     * where the tables fail that too, the site is left running until a step
     * finds it stalled, and the job is read abandoned once no step comes
     */
    private function fail(Job $job, JobSite $site, Throwable $exception): void
    {
        $now      = $this->clock->now();
        $reason   = Reason::of($exception);
        $failed   = $site->failed($reason, $now);
        $stoppage = new FailureStoppage($reason);

        try {
            $this->unitOfWork->run(
                fn() => $this->stop($job, $failed, $stoppage, $now),
            );
        } catch (DatabaseException) {
            // the failure the step throws on is the one that ended it
        }
    }

    /**
     * saves the site as it ended and stops its job;
     * the unit of work that calls it keeps both or neither
     *
     * @throws DatabaseException
     */
    private function stop(
        Job $job,
        JobSite $site,
        Stoppage $stoppage,
        DateTimeImmutable $time,
    ): void {
        $this->sites->save($site);
        $this->jobs->stop($job->id, $stoppage, $time);
    }

    /**
     * settles the job after the step and gives the step:
     * the sites whose last call began longer ago than a call may last
     * and never ended are left incomplete, then the job is completed
     * where no site is left, none to claim and none to call again.
     * a step that finished its own site settles after it wrote its row,
     * so of two steps ending at once the later sees the other's site completed
     *
     * @throws NotFoundException
     * @throws DatabaseException
     */
    private function settle(
        JobId $jobId,
        ?JobSite $site = null,
        ?object $answer = null,
        ?Reason $reason = null,
    ): Step {
        $job          = $this->job($jobId);
        $hasSitesLeft = false;

        if (State::Running === $job->state) {
            $now = $this->clock->now();

            foreach ($this->sites->stalled(
                $jobId,
                Policy::silenceStartTime($now),
            ) as $stalled) {
                $this->sites->abandon($stalled->abandoned($now));
            }

            $hasSitesLeft = null !== $this->siteDirectory->nextAfter(
                $job->claimedSiteId,
                SiteFields::covered($job->parameters->siteFilter),
            )
                || $this->sites->hasRunning($jobId);

            if (! $hasSitesLeft) {
                $this->jobs->complete($jobId, $now);
            }

            $job = $this->job($jobId);
        }

        return new Step(
            $job,
            hasSitesLeft: $hasSitesLeft,
            siteId: $site?->id,
            siteState: $site?->state,
            siteConclusion: $site?->conclusion,
            answer: $answer,
            reason: $reason,
        );
    }
}
