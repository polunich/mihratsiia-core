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

use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;

/**
 * the lock of each job: a process holds it while it performs the job,
 * so every other tells that the job is at work, and a step asked for by itself
 * holds it as it takes its site (`ServeNextSite`)
 *
 * @internal
 */
final readonly class Locks
{
    public function __construct(
        private Lock $lock,
    ) {}

    public function of(JobId $jobId): Lock
    {
        return $this->lock->forPurpose(
            QualifiedName::PLATFORM_NAMESPACE,
            self::purposeOf($jobId),
        );
    }

    /**
     * the connection id of the process that holds the lock of each job,
     * null for a job whose lock is free, asked about at once
     *
     * @param list<JobId> $jobIds
     *
     * @return array<int, int|null> by the value of the job id
     *
     * @throws LockUnavailableException
     */
    public function holdersOf(array $jobIds): array
    {
        $holders = $this->lock->holdersOf(
            QualifiedName::PLATFORM_NAMESPACE,
            array_map(self::purposeOf(...), $jobIds),
        );
        $byJob = [];

        foreach ($jobIds as $jobId) {
            $byJob[$jobId->value] = $holders[self::purposeOf($jobId)];
        }

        return $byJob;
    }

    private static function purposeOf(JobId $jobId): string
    {
        return 'job_' . $jobId->value;
    }
}
