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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Migrate;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\HasOutcomes;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\HasConclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * what a migrate run did: an outcome per migration and target it touched,
 * its refusals, and whether it completed
 *
 * @api
 */
final readonly class MigrateReport implements Report
{
    use HasConclusion;
    use HasOutcomes;

    /**
     * @param list<Outcome> $outcomes in the order the run recorded them
     * @param list<Refusal> $refusals
     */
    public function __construct(
        public RunId $runId,
        array $outcomes = [],
        array $refusals = [],
        private bool $isComplete = true,
    ) {
        $this->outcomes = $outcomes;
        $this->refusals = $refusals;
    }

    /**
     * the migrations it applied
     */
    #[Override]
    public function changedCount(): int
    {
        return count($this->outcomesWith(Result::Applied));
    }

    /**
     * false when the time limit stopped the migrate run
     * before every outstanding migration was applied
     */
    #[Override]
    public function isComplete(): bool
    {
        return $this->isComplete;
    }

    #[Override]
    public function hasProgressed(): bool
    {
        return $this->changedCount() > 0
            || [] !== $this->outcomesWith(Result::Paused);
    }
}
