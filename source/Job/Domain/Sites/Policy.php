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
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\StopCause;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Seconds;
use Polunich\Mihratsiia\Core\Site\Domain\Processes;

/**
 * the rules a job follows, in one place,
 * whoever performs it and whatever its kind:
 * how long a step of it may take, when it is abandoned,
 * and what a site and a job came to
 */
final readonly class Policy
{
    /**
     * the silence after which a call of a site that began and never ended
     * is gone, and so is whoever asked for the steps of a job
     * whose lock no process holds:
     * twice the longest wait of a call to another site
     */
    public const int SILENCE_SECONDS = 2 * Processes::LONGEST_WAIT_SECONDS;

    private function __construct() {}

    /**
     * the limits of a step asked for by itself: no wait for the lock,
     * and nothing started past half the longest wait of a call to another site,
     * so the step ends within the silence
     * after which a call that never ended is taken for gone
     */
    public static function stepLimits(): Limits
    {
        return Limits::forCallerWaiting(Processes::LONGEST_WAIT_SECONDS);
    }

    /**
     * the moment the silence that abandons began, as seen at the time:
     * a call begun before it never ended, and a job that recorded no activity
     * since is abandoned, unless a process holds its lock
     */
    public static function silenceStartTime(
        DateTimeImmutable $time,
    ): DateTimeImmutable {
        return Seconds::before($time, self::SILENCE_SECONDS);
    }

    /**
     * what a site came to: the graver of what its calls came to so far,
     * what the answer of its last call came to, and what its state comes to:
     * a failed call an error, a site not reached or left incomplete a warning
     *
     * @param Conclusion|null $answered what the answer of the last call came
     *                                  to, null where none answered
     * @param Conclusion|null $before what the calls before came to,
     *                                null before the first ended
     */
    public static function siteConclusion(
        JobSiteState $state,
        ?Conclusion $answered,
        ?Conclusion $before,
    ): Conclusion {
        $ofState = match ($state) {
            JobSiteState::Failed => Conclusion::Error,
            JobSiteState::Unreached,
            JobSiteState::Incomplete => Conclusion::Warning,
            JobSiteState::Running,
            JobSiteState::Completed => Conclusion::Success,
        };

        return $ofState
            ->graver($answered ?? Conclusion::Success)
            ->graver($before ?? Conclusion::Success);
    }

    /**
     * what the job came to, from what its sites came to and where it stands:
     * a job left before its end, stopped by its operator or abandoned,
     * comes to a warning at least, since sites of it may not have been served;
     * one stopped by anything else to an error
     */
    public static function jobConclusion(Job $job): Conclusion
    {
        return match (true) {
            State::Stopped === $job->state
                && StopCause::Operator !== $job->stoppage?->cause,
            $job->totals->errorCount > 0 => Conclusion::Error,
            State::Stopped === $job->state,
            State::Abandoned === $job->state,
            $job->totals->warningCount > 0 => Conclusion::Warning,
            default                        => Conclusion::Success,
        };
    }
}
