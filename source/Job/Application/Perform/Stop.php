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

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\OperatorStoppage;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * stops a job for its operator: the steps in flight end as they are,
 * and a step of a stopped job claims no site.
 * a job that already ended is left as it is
 *
 * @internal
 */
final readonly class Stop
{
    public function __construct(
        private Jobs $jobs,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws NotFoundException
     * @throws DatabaseException
     */
    public function __invoke(JobId $jobId): Job
    {
        $this->jobs->stop($jobId, new OperatorStoppage(), $this->clock->now());

        $job = $this->jobs->find($jobId);

        if (null === $job) {
            throw NotFoundException::withId($jobId);
        }

        return $job;
    }
}
