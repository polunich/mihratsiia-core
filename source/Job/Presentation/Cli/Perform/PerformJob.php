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

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Perform;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia job perform`
 */
final readonly class PerformJob
{
    /**
     * @param Closure(): Perform $perform
     */
    public function __construct(
        private Closure $perform,
        private JobArgument $argument,
        private JobEndPrinter $end,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * performs a job to its end, from where it was left
     *
     * a job is left running where its client, its page or its process went
     * away, or where code started it for another process to perform.
     * this process serves the sites left to it, a site whose work was cut
     * short first, and prints where each stands as its call ends;
     * what the work did on a site is kept with the job. a job another process
     * performs is refused, and one that already ended is told as it ended
     *
     * ## OPTIONS
     *
     * <job>
     * : the id of the job
     *
     * ## EXIT STATUS
     *
     * * 0: the job came to success
     * * 1: a site came to an error or was not reached, the job was stopped,
     *   another process performs the job or a step of it,
     *   no job of the id is kept, the id is no positive integer,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia job perform 12
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $jobId = $this->argument->id($args[0] ?? '');

        try {
            $job = ($this->perform)()(
                $jobId,
                Limits::unbounded(),
                $this->printStep(...),
            );
        } catch (
            LockUnavailableException
            |DatabaseException
            |ListenerFailedException
            |Explained $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->end->print($job, sprintf(
            'job %d is %s, %d of %d site(s) completed',
            $job->id->value,
            $job->state->value,
            $job->totals->completedCount,
            $job->siteCount,
        ));
    }

    /**
     * @throws DatabaseException
     */
    private function printStep(Step $step): void
    {
        if (null === $step->siteId || null === $step->siteState) {
            return;
        }

        $this->console->log(sprintf(
            'site %s: %s%s',
            $this->printer->address($step->siteId),
            $step->callsAgain()
                ? 'not done, to be called again'
                : $step->siteState->value,
            null === $step->reason
                ? ''
                : ', ' . $this->printer->reason($step->reason),
        ));
    }
}
