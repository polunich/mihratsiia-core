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

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;

/**
 * a rollback with everything checked: its plan, and each migration to undo
 * with its row
 *
 * @internal
 */
final readonly class CheckedRollback
{
    /**
     * @param list<array{
     *     Entry,
     *     Reversible|BatchedReversible,
     * }> $undoable in the order of the rollback, without those the plan refuses
     */
    public function __construct(
        public RollbackPlan $plan,
        public array $undoable,
    ) {}
}
