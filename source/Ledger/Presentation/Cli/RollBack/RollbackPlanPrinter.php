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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\RollBack;

use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;

/**
 * the lines a dry run of a rollback prints of a plan
 */
final readonly class RollbackPlanPrinter
{
    public function __construct(
        private Console $console,
        private ReportPrinter $reports,
    ) {}

    /**
     * a line for each migration the rollback would undo, in its order,
     * then its refusals
     *
     * @param bool $isHeldBack whether the rollback would undo none of them
     */
    public function print(RollbackPlan $plan, bool $isHeldBack): void
    {
        $verb = $isHeldBack ? 'held back' : 'would undo';

        foreach ($plan->migrations as $applied) {
            $this->console->log(
                sprintf(
                    '%-10s  %s  %s',
                    $verb,
                    $applied->migrationId->label(),
                    $applied->target->label(),
                ),
            );
        }

        $this->reports->refusals($plan->refusals);
    }
}
