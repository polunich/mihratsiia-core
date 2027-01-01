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

namespace Polunich\Mihratsiia\Core\Job\Domain\Sites;

use DateTimeImmutable;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\SiteAnswer;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * one site a job reached: where it stands in the job, how often it was called,
 * why it was not reached, failed or left incomplete (`Reason`),
 * and the conclusion its calls came to.
 * each transition gives the site anew, judged by the job's policy;
 * what the work did on the site is the module's of the kind to keep
 */
final readonly class JobSite
{
    /**
     * why a site whose call never ended is left incomplete
     */
    public const string NEVER_ENDED = QualifiedName::PLATFORM_NAMESPACE
        . '/site call never ended';

    /**
     * why a site is left incomplete whose last call did not move its work on:
     * another would do no better
     */
    public const string NO_PROGRESS = QualifiedName::PLATFORM_NAMESPACE
        . '/site call without progress';

    /**
     * why a site whose work is not done is left incomplete
     * by a job that calls each site once
     */
    public const string CALLED_ONCE = QualifiedName::PLATFORM_NAMESPACE
        . '/site called once';

    /**
     * @param int $callCount the calls of the site so far,
     *                       the running one included
     * @param DateTimeImmutable|null $callFinishTime when its last call ended,
     *                                               null while that runs,
     *                                               or where it never ended
     * @param Conclusion|null $conclusion what the site came
     *                                    to when its last call ended,
     *                                    the graver of what its calls came to,
     *                                    as the job's policy judged it;
     *                                    null while its first call runs
     */
    public function __construct(
        public JobId $jobId,
        public SiteId $id,
        public JobSiteState $state,
        public int $callCount,
        public DateTimeImmutable $startTime,
        public DateTimeImmutable $callTime,
        public ?DateTimeImmutable $callFinishTime,
        public ?DateTimeImmutable $finishTime,
        public ?Reason $reason,
        public ?Conclusion $conclusion,
    ) {}

    /**
     * the site as the job calls it for the first time
     */
    public static function begun(
        JobId $jobId,
        SiteId $siteId,
        DateTimeImmutable $time,
    ): self {
        return new self(
            $jobId,
            $siteId,
            JobSiteState::Running,
            1,
            $time,
            $time,
            null,
            null,
            null,
            null,
        );
    }

    /**
     * whether the site is to be called again: its last call ended,
     * and its work is not done
     */
    public function isWaiting(): bool
    {
        return JobSiteState::Running === $this->state
            && null !== $this->callFinishTime;
    }

    /**
     * the site as the job calls it once more;
     * what the calls before came to stays
     *
     * @throws LogicException when its last call is still under way or ended it
     */
    public function calledAgain(DateTimeImmutable $time): self
    {
        if (! $this->isWaiting()) {
            throw new LogicException(
                sprintf(
                    'site %d of job %d does not wait to be called again',
                    $this->id->value,
                    $this->jobId->value,
                ),
            );
        }

        return new self(
            $this->jobId,
            $this->id,
            JobSiteState::Running,
            $this->callCount + 1,
            $this->startTime,
            $time,
            null,
            null,
            $this->reason,
            $this->conclusion,
        );
    }

    /**
     * the site as the answer of its process leaves it,
     * read by the kind of the job: completed where the work is done,
     * running to be called again where the job goes on, calls its sites again
     * and the call moved the work on, incomplete otherwise
     *
     * @param bool $callsSitesAgain as the parameters of the job tell it
     */
    public function answered(
        SiteAnswer $answer,
        bool $callsSitesAgain,
        DateTimeImmutable $time,
    ): self {
        [$state, $reason] = match (true) {
            $answer->isComplete          => [JobSiteState::Completed, null],
            null !== $answer->stopReason => [
                JobSiteState::Incomplete,
                $answer->stopReason,
            ],
            ! $callsSitesAgain => [
                JobSiteState::Incomplete,
                new Reason(self::CALLED_ONCE),
            ],
            $answer->hasProgressed => [JobSiteState::Running, null],
            default                => [
                JobSiteState::Incomplete,
                new Reason(self::NO_PROGRESS),
            ],
        };

        return $this->ended($state, $reason, $answer->conclusion, $time);
    }

    public function unreached(Reason $reason, DateTimeImmutable $time): self
    {
        return $this->ended(JobSiteState::Unreached, $reason, null, $time);
    }

    public function failed(Reason $reason, DateTimeImmutable $time): self
    {
        return $this->ended(JobSiteState::Failed, $reason, null, $time);
    }

    /**
     * the site as it is left where its call began longer ago than a call
     * may last and never ended: the process that served it died
     */
    public function abandoned(DateTimeImmutable $time): self
    {
        return $this->left(
            JobSiteState::Incomplete,
            new Reason(self::NEVER_ENDED),
            null,
            callFinishTime: null,
            finishTime: $time,
        );
    }

    /**
     * the site as the end of its last call leaves it,
     * finished unless it is to be called again
     *
     * @param Conclusion|null $answered what the answer of the call came to,
     *                                  null for a call no process answered
     */
    private function ended(
        JobSiteState $state,
        ?Reason $reason,
        ?Conclusion $answered,
        DateTimeImmutable $time,
    ): self {
        return $this->left(
            $state,
            $reason,
            $answered,
            callFinishTime: $time,
            finishTime: JobSiteState::Running === $state ? null : $time,
        );
    }

    /**
     * the site in its new state, its conclusion the graver of the one so far
     * and the new
     */
    private function left(
        JobSiteState $state,
        ?Reason $reason,
        ?Conclusion $answered,
        ?DateTimeImmutable $callFinishTime,
        ?DateTimeImmutable $finishTime,
    ): self {
        return new self(
            $this->jobId,
            $this->id,
            $state,
            $this->callCount,
            $this->startTime,
            $this->callTime,
            $callFinishTime,
            $finishTime,
            $reason,
            Policy::siteConclusion($state, $answered, $this->conclusion),
        );
    }
}
