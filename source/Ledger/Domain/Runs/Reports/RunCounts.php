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

/**
 * what runs came to: one run, those of a job on one site of it,
 * or those of a job summed over its sites
 *
 * @api
 */
final readonly class RunCounts
{
    /**
     * @param int $changedCount what the runs changed: the migrations applied
     *                          by a migrate run, realigned, marked deleted
     *                          or forgotten by a repair, undone by a rollback
     *                          or forgotten by a forget, and the owner
     *                          a hand-over recorded or handed over,
     *                          or a forget dropped
     * @param int $failedCount the migrations that failed, or whose undoing did
     * @param int $refusalCount the extensions and migrations refused
     */
    public function __construct(
        public int $changedCount = 0,
        public int $failedCount = 0,
        public int $refusalCount = 0,
    ) {}

    /**
     * @internal
     */
    public static function of(Report $report): self
    {
        return new self(
            $report->changedCount(),
            $report->failedCount(),
            count($report->refusals()),
        );
    }

    /**
     * an error where a migration failed, a warning where an extension
     * or a migration was refused, a success otherwise
     */
    public function conclusion(): Conclusion
    {
        return match (true) {
            $this->failedCount > 0  => Conclusion::Error,
            $this->refusalCount > 0 => Conclusion::Warning,
            default                 => Conclusion::Success,
        };
    }
}
