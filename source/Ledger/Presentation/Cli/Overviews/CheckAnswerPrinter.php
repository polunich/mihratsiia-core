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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\AnswerPrinter;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the lines of `wp mihratsiia migration check`:
 * the counts of each site checked, and how many sites were
 *
 * @implements AnswerPrinter<StatusSummary>
 */
final readonly class CheckAnswerPrinter implements AnswerPrinter
{
    public function __construct(
        private Console $console,
        private Printer $printer,
    ) {}

    #[Override]
    public function print(object $answer): void
    {
        $this->console->log(sprintf(
            'site %s  %d outstanding, %d failed, %d invalid, %d refused',
            $this->printer->address($answer->siteId),
            (int) $answer->outstandingCount,
            (int) $answer->failedCount,
            (int) $answer->invalidCount,
            (int) $answer->refusalCount,
        ));
    }

    #[Override]
    public function summary(Job $job): string
    {
        return sprintf('%d site(s) checked', $job->totals->completedCount);
    }
}
