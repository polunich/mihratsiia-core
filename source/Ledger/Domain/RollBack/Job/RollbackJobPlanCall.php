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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * reads what a rollback of a job would undo of the parts of it
 * that the code of one site undoes: a plan for each part, in their order
 *
 * @implements Call<JobRollbackPlan>
 */
final readonly class RollbackJobPlanCall implements Call
{
    public const string KIND = Area::NAMESPACE_NAME . '/rollback-job-plan';

    /**
     * @param JobId $undoneJobId the job of the parts
     * @param list<AppliedPart> $parts
     */
    public function __construct(
        public JobId $undoneJobId,
        public array $parts,
    ) {}

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function answerClass(): string
    {
        return JobRollbackPlan::class;
    }

    #[Override]
    public function narrowedTo(Limits $bound): static
    {
        return $this;
    }
}
