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

use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * one step of a job asked for by itself (`ServeNextSite`):
 * a client asks for the steps of its job one by one,
 * as many at a time as the kind of the job serves.
 * no lock tells the others of such a step,
 * so it is kept within the limits of the policy (`Policy::stepLimits()`),
 * past which they would take it for one that never ends
 *
 * @internal
 */
final readonly class PerformStep
{
    public function __construct(
        private ServeNextSite $serveNextSite,
    ) {}

    /**
     * @param Limits $budget the limits of the process the step runs in
     *
     * @throws NotFoundException
     * @throws PerformedElsewhereException when another process performs the job
     * @throws Explained what the work of the job's kind explains,
     *                   which failed the site
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    public function __invoke(JobId $jobId, Limits $budget): Step
    {
        return ($this->serveNextSite)(
            $jobId,
            Policy::stepLimits()->narrowedTo($budget),
        );
    }
}
