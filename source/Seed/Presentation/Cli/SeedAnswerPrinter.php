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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\AnswerPrinter;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\RefusalPrinter;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedReport;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * prints what each call of a site did with the seeds, and counts
 * those that completed over the job
 *
 * @implements AnswerPrinter<SeedReport>
 */
final class SeedAnswerPrinter implements AnswerPrinter
{
    private int $completedCount = 0;

    public function __construct(
        private readonly Console $console,
        private readonly Printer $printer,
        private readonly RefusalPrinter $refusals,
    ) {}

    /**
     * each outcome with the lines its seed logged and its error,
     * then the refusals
     */
    #[Override]
    public function print(object $answer): void
    {
        $this->completedCount += $answer->completedCount();

        foreach ($answer->outcomes as $outcome) {
            $this->console->log(sprintf(
                '%-9s  %s  %s',
                $outcome->state->value,
                $outcome->seedId->label(),
                $outcome->target->label(),
            ));

            foreach ($outcome->messages as $message) {
                $this->console->log('    ' . $message);
            }

            if (null !== $outcome->error) {
                $this->console->warning(
                    $this->printer->reason($outcome->error),
                );
            }
        }

        $this->refusals->print($answer->refusals);
    }

    #[Override]
    public function summary(Job $job): string
    {
        return sprintf('%d seed(s) completed', $this->completedCount);
    }
}
