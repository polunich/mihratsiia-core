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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack;

use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\FindUndoneRun;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\UndoneRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;

/**
 * undoes one migrate run whole (`UndoRun`), the one named or the latest.
 * the latest run is chosen once for a job, which may call the site
 * several times: a run that applied something since is not what it undoes
 *
 * @internal
 */
final readonly class RollBack
{
    public function __construct(
        private FindUndoneRun $findUndoneRun,
        private RunHistory $history,
        private UndoRun $undoRun,
    ) {}

    /**
     * @param RunId|null $runId null for the run the job undid here before,
     *                          or else for the latest migrate run that applied
     *                          a versioned migration of a registered extension
     * @param JobId $jobId the job the rollback is a step of
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers, or a listener
     *                                 of the rollback's events throws
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(
        ?RunId $runId,
        Limits $limits,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        return ($this->undoRun)(
            fn(): ?UndoneRun => $this->undoneRun($runId, $jobId),
            $limits,
            $origin,
            $jobId,
        );
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function undoneRun(?RunId $runId, JobId $jobId): ?UndoneRun
    {
        return ($this->findUndoneRun)(
            $runId ?? $this->history->undoneId($jobId),
        );
    }
}
