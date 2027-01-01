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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan;

use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * tells what a rollback in this process would undo, and what it would refuse,
 * as the rollback itself checks it (`CheckRollback`). it takes no lock,
 * records no run and writes nothing
 *
 * @internal
 */
final readonly class PlanRollback
{
    public function __construct(
        private FindUndoneRun $findUndoneRun,
        private CheckRollback $checkRollback,
        private Ownership $ownership,
    ) {}

    /**
     * @param RunId|null $runId null for the latest migrate run that applied
     *                          a versioned migration of a registered extension
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(?RunId $runId): RollbackPlan
    {
        return $this->planOf(($this->findUndoneRun)($runId));
    }

    /**
     * what a rollback of the whole job would undo of one run of it
     * on the targets of the selection
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function ofJob(
        JobId $jobId,
        RunId $runId,
        Selection $selection,
    ): RollbackPlan {
        $run = ($this->findUndoneRun)($runId);

        return $this->planOf(
            $run?->withSelection($selection)->withJob($jobId),
        );
    }

    /**
     * @throws DatabaseException
     */
    private function planOf(?UndoneRun $run): RollbackPlan
    {
        if (null === $run) {
            return new RollbackPlan(null);
        }

        $checked = ($this->checkRollback)(
            $run,
            $this->ownership->refusals(...),
        );

        return $checked->plan;
    }
}
