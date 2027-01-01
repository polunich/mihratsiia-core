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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\FindUndoneRun;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\UndoneRun;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\UndoRun;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedPart;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedParts;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * undoes the latest migrate run of a job that left something applied
 * on the targets this process undoes it on: one run a call, as each is a run
 * of the history. it is complete once no run is left there, so a caller
 * calls again until then
 *
 * @internal
 */
final readonly class RollBackJob
{
    public function __construct(
        private AppliedParts $appliedParts,
        private FindUndoneRun $findUndoneRun,
        private UndoRun $undoRun,
        private Networks $networks,
        private Sites $sites,
    ) {}

    /**
     * @param JobId $undoneJobId the job whose runs are undone, one that ended
     * @param Selection $selection the site of the process, or the targets above
     *                             the sites, once nothing of the job is left
     *                             on a site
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
        JobId $undoneJobId,
        Selection $selection,
        Limits $limits,
        Origin $origin,
        JobId $jobId,
    ): RollBackReport {
        $report = ($this->undoRun)(
            fn(): ?UndoneRun => $this->undoneRun($undoneJobId, $selection),
            $limits,
            $origin,
            $jobId,
        );

        if (Conclusion::Success !== $report->conclusion()) {
            return $report;
        }

        return null === $this->nextPart($undoneJobId, $selection)
            ? $report
            : $report->withRunsLeft();
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function undoneRun(
        JobId $undoneJobId,
        Selection $selection,
    ): ?UndoneRun {
        $part = $this->nextPart($undoneJobId, $selection);

        if (null === $part) {
            return null;
        }

        return ($this->findUndoneRun)($part->runId)
            ?->withSelection($selection);
    }

    /**
     * the latest run left on the targets, null where none is,
     * or where the process of another site is to undo it
     *
     * @throws DatabaseException
     */
    private function nextPart(
        JobId $undoneJobId,
        Selection $selection,
    ): ?AppliedPart {
        $part = $this->appliedParts->of($undoneJobId, $selection)[0] ?? null;

        if (null === $part) {
            return null;
        }

        $siteId = $part->siteId($this->networks);

        return null === $siteId || $siteId->equals($this->sites->servedId())
            ? $part
            : null;
    }
}
