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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a rollback would do, read without undoing anything:
 * the migrations it would undo, and its refusals,
 * any of which keeps it from undoing them all.
 * the rollback checks everything again as it runs
 *
 * @api
 */
final readonly class RollbackPlan
{
    /**
     * @param RunId|null $undoneRunId the migrate run it would undo,
     *                                null where it finds none
     * @param list<AppliedMigration> $migrations the versioned migrations
     *                                           the run applied that are
     *                                           applied still, in the order
     *                                           the rollback takes them,
     *                                           the last applied first,
     *                                           those refused included
     * @param list<Refusal> $refusals
     */
    public function __construct(
        public ?RunId $undoneRunId,
        public array $migrations = [],
        public array $refusals = [],
    ) {}
}
