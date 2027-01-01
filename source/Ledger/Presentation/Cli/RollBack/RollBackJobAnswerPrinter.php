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

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\AnswerPrinter;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * the lines of `wp mihratsiia migration rollback --job=<id>`:
 * what each call undid, and how many migrations of the job
 *
 * @implements AnswerPrinter<RollBackReport>
 */
final class RollBackJobAnswerPrinter implements AnswerPrinter
{
    private int $undoneCount = 0;

    /**
     * @param JobId $undoneJobId the job whose runs are undone
     */
    public function __construct(
        private readonly JobId $undoneJobId,
        private readonly ReportPrinter $reports,
    ) {}

    #[Override]
    public function print(object $answer): void
    {
        $this->undoneCount += $answer->changedCount();

        $this->reports->report($answer);
    }

    #[Override]
    public function summary(Job $job): string
    {
        $isAboveSites = $job->parameters instanceof RollBackNetworkParameters;

        return sprintf(
            '%d migration(s) of job %d rolled back %s',
            $this->undoneCount,
            $this->undoneJobId->value,
            $isAboveSites ? 'above the sites' : 'on the sites',
        );
    }
}
