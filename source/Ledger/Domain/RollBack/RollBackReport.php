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

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\HasOutcomes;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\HasConclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a rollback did: an outcome per migration and target it undid or failed
 * to undo, and its refusals
 *
 * @api
 */
final readonly class RollBackReport implements Report
{
    use HasConclusion;
    use HasOutcomes;

    /**
     * @param RunId|null $undoneRunId the migrate run it undid,
     *                                null where it found none
     * @param list<Outcome> $outcomes in the order the run recorded them
     * @param list<Refusal> $refusals
     */
    public function __construct(
        public ?RunId $undoneRunId,
        array $outcomes = [],
        array $refusals = [],
    ) {
        $this->outcomes = $outcomes;
        $this->refusals = $refusals;
    }

    /**
     * the migrations it undid
     */
    #[Override]
    public function changedCount(): int
    {
        return count($this->outcomesWith(Result::RolledBack));
    }

    /**
     * a rollback ignores the time limit: stopping halfway would leave a migrate
     * run half undone
     */
    #[Override]
    public function isComplete(): bool
    {
        return true;
    }

    #[Override]
    public function hasProgressed(): bool
    {
        return $this->changedCount() > 0;
    }
}
