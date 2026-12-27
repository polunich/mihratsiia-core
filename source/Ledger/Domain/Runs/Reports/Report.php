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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a run of any kind reports:
 * what it changed and the migrations that failed, what it refused,
 * the conclusion of both, and whether it went through everything it had to
 *
 * @api
 */
interface Report
{
    /**
     * what the run changed: the migrations applied
     * by a migrate run on its targets, undone by a rollback, realigned,
     * marked deleted or forgotten by a repair or forgotten by a forget,
     * and the owner of an extension a hand-over recorded or handed over,
     * or a forget dropped
     */
    public function changedCount(): int;

    /**
     * the migrations that failed, or whose undoing did
     */
    public function failedCount(): int;

    /**
     * @return list<Refusal>
     */
    public function refusals(): array;

    /**
     * an error where a migration failed, a warning where an extension
     * or a migration was refused, a success otherwise
     */
    public function conclusion(): Conclusion;

    /**
     * false where a time limit stopped the run with work left
     */
    public function isComplete(): bool;

    /**
     * whether the run moved its work on, by a change
     * or by a step of a batched migration: one that a time limit stopped
     * before it did would do no better run again within the same limit
     */
    public function hasProgressed(): bool;
}
