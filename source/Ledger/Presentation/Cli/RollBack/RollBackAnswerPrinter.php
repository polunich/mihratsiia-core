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
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\AnswerPrinter;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;

/**
 * the lines of `wp mihratsiia migration rollback`:
 * what the rollback undid, and how many migrations of which migrate run
 *
 * @implements AnswerPrinter<RollBackReport>
 */
final class RollBackAnswerPrinter implements AnswerPrinter
{
    /**
     * the migrate run the rollback undid, as its site answered
     */
    private ?RunId $undone = null;

    private int $undoneCount = 0;

    public function __construct(
        private readonly ReportPrinter $reports,
    ) {}

    #[Override]
    public function print(object $answer): void
    {
        $this->undone = $answer->undoneRunId;
        $this->undoneCount += $answer->changedCount();

        $this->reports->report($answer);
    }

    #[Override]
    public function summary(Job $job): string
    {
        if (null === $this->undone) {
            return Conclusion::Success === Policy::jobConclusion($job)
                ? 'no migrate run to roll back'
                : 'no migrate run rolled back';
        }

        return sprintf(
            '%d migration(s) of run %d rolled back',
            $this->undoneCount,
            $this->undone->value,
        );
    }
}
