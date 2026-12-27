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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform;

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\ExplainedStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\Stoppage;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * tells how a job a command performed ended:
 * the command ends with exit code 1 unless the job came to success
 */
final readonly class JobEndPrinter
{
    public function __construct(
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * @param string $summary what the job came to, in one line
     */
    public function print(Job $job, string $summary): void
    {
        if ($job->totals->incompleteCount > 0) {
            $this->console->warning(
                sprintf(
                    '%1$d site(s) left incomplete: `wp mihratsiia job site list %2$d` tells why, and another job of the kind goes on with them',
                    $job->totals->incompleteCount,
                    $job->id->value,
                ),
            );
        }

        if (
            State::Completed === $job->state
            && Conclusion::Success === Policy::jobConclusion($job)
        ) {
            $this->console->success($summary);

            return;
        }

        $failures = [$summary];

        if (State::Running === $job->state) {
            $failures[] = sprintf(
                'a step of the job is under way in another process; perform the job again once that ended, with `wp mihratsiia job perform %d`',
                $job->id->value,
            );
        }

        if (null !== $job->stoppage) {
            $failures[] = 'stopped: ' . $this->stoppage($job->stoppage);
        }

        if ($job->totals->unreachedCount > 0) {
            $failures[] = sprintf(
                '%d site(s) not reached',
                $job->totals->unreachedCount,
            );
        }

        if ($job->totals->errorCount > 0) {
            $failures[] = sprintf(
                '%d site(s) came to an error above',
                $job->totals->errorCount,
            );
        }

        $this->console->fail(implode('; ', $failures));
    }

    /**
     * why the job stopped, as the console tells it
     */
    private function stoppage(Stoppage $stoppage): string
    {
        if ($stoppage instanceof ExplainedStoppage) {
            return $this->printer->reason($stoppage->reason);
        }

        return 'the operator stopped it';
    }
}
