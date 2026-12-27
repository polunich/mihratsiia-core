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

namespace Polunich\Mihratsiia\Core\Job\Application\Perform;

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * whether a step of the job may still be under way, whatever its state
 * and whoever started it: while a process holds the lock of the job,
 * as the one that performs it does, or while the job recorded activity
 * within the silence of the policy, since a step begun before then may still
 * run. a running job of which neither holds is abandoned (`Reader`)
 *
 * @internal
 */
final readonly class IsBeingPerformed
{
    public function __construct(
        private Locks $locks,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws LockUnavailableException
     */
    public function __invoke(Job $job): bool
    {
        return $this->ofEach([$job])[$job->id->value];
    }

    /**
     * the answer for each of the jobs; the locks of those whose activity
     * is older than the silence are asked about at once
     *
     * @param list<Job> $jobs
     *
     * @return array<int, bool> by the value of the job id
     *
     * @throws LockUnavailableException
     */
    public function ofEach(array $jobs): array
    {
        $silenceStart = Policy::silenceStartTime($this->clock->now());
        $isSilent     = static fn(Job $job): bool
            => $job->activityTime < $silenceStart;
        $holders = $this->locks->holdersOf(
            array_map(
                static fn(Job $job): JobId => $job->id,
                array_values(array_filter($jobs, $isSilent)),
            ),
        );
        $answers = [];

        foreach ($jobs as $job) {
            $answers[$job->id->value] = ! $isSilent($job)
                || null !== $holders[$job->id->value];
        }

        return $answers;
    }
}
