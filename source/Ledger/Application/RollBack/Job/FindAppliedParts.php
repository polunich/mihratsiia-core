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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job;

use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedPart;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedParts;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * finds what is left applied of a job that ended: a job neither completed
 * nor stopped may be performed on, and would apply again what was undone.
 * an ended one applies nothing more, so of what is found here nothing is added,
 * and a rollback of another process only takes away
 *
 * @internal
 */
final readonly class FindAppliedParts
{
    public function __construct(
        private Jobs $jobs,
        private AppliedParts $appliedParts,
    ) {}

    /**
     * @return list<AppliedPart> in the order a rollback takes them;
     *                           none of a job that applied nothing,
     *                           or that the network does not have
     *
     * @throws JobRollbackRefusedException when the job did not end
     * @throws DatabaseException
     */
    public function __invoke(JobId $jobId): array
    {
        $this->requireEnded($jobId);

        return $this->appliedParts->of($jobId, Selection::everything());
    }

    /**
     * those of the runs that a process of the site executed
     *
     * @return list<AppliedPart> as `__invoke()` gives them
     *
     * @throws JobRollbackRefusedException when the job did not end
     * @throws DatabaseException
     */
    public function executedOn(JobId $jobId, SiteId $siteId): array
    {
        $this->requireEnded($jobId);

        return $this->appliedParts->executedOn($jobId, $siteId);
    }

    /**
     * @throws JobRollbackRefusedException when the job did not end
     * @throws DatabaseException
     */
    private function requireEnded(JobId $jobId): void
    {
        if (State::Running === $this->jobs->find($jobId)?->state) {
            throw JobRollbackRefusedException::notEnded($jobId);
        }
    }
}
