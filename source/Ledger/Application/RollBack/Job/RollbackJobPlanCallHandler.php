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

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\PlanRollback;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollbackJobPlanCall;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\CallHandler;

/**
 * reads what a rollback of a job would undo of the parts of the call
 *
 * @internal
 *
 * @implements CallHandler<RollbackJobPlanCall, JobRollbackPlan>
 */
final readonly class RollbackJobPlanCallHandler implements CallHandler
{
    public function __construct(
        private PlanRollback $planRollback,
    ) {}

    #[Override]
    public function callClass(): string
    {
        return RollbackJobPlanCall::class;
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    #[Override]
    public function handle(Call $call): JobRollbackPlan
    {
        $plans = [];

        foreach ($call->parts as $part) {
            $plans[] = $this->planRollback->ofJob(
                $call->undoneJobId,
                $part->runId,
                $part->selection(),
            );
        }

        return new JobRollbackPlan($plans);
    }
}
