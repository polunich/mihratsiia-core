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

use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what a rollback of a whole job would do, read without undoing anything.
 * the rollback checks everything again as it runs
 *
 * @api
 */
final readonly class JobRollbackPlan
{
    /**
     * @param list<RollbackPlan> $plans one for each run and each site it left
     *                                  a migration on, then for the runs
     *                                  that left one above the sites,
     *                                  in the order the rollback takes them;
     *                                  none where nothing is left to undo
     * @param array<int, Reason> $unreachedReasons why the plan of a site
     *                                             could not be read, by its id
     */
    public function __construct(
        public array $plans,
        public array $unreachedReasons = [],
    ) {}

    /**
     * whether something keeps the rollback from undoing the whole job:
     * a refusal of a plan, or a site whose plan is not known.
     * a rollback started over it undoes what comes before that and stops there
     */
    public function isRefused(): bool
    {
        return [] !== $this->unreachedReasons || [] !== $this->refusals();
    }

    /**
     * the refusals of every plan, in the order of the plans
     *
     * @internal
     *
     * @return list<Refusal>
     */
    public function refusals(): array
    {
        return array_merge(
            ...array_map(
                static fn(RollbackPlan $plan): array => $plan->refusals,
                $this->plans,
            ),
        );
    }
}
