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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * gathers what a migrate run comes to while it goes from target to target,
 * and builds its report once it ends: a report handed out never changes
 *
 * @internal
 */
final class MigrateReportBuilder
{
    /**
     * @var list<Outcome>
     */
    private array $outcomes = [];

    private bool $isComplete = true;

    public function __construct(
        public readonly RunId $runId,
    ) {}

    public function add(Outcome $outcome): void
    {
        $this->outcomes[] = $outcome;
    }

    public function markIncomplete(): void
    {
        $this->isComplete = false;
    }

    /**
     * @param list<Refusal> $refusals what the run refused
     */
    public function report(array $refusals): MigrateReport
    {
        return new MigrateReport(
            $this->runId,
            $this->outcomes,
            $refusals,
            isComplete: $this->isComplete,
        );
    }
}
