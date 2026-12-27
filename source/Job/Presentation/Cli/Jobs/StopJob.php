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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs;

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Stop;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia job stop`
 */
final readonly class StopJob
{
    /**
     * @param Closure(): Stop $stop
     */
    public function __construct(
        private Closure $stop,
        private JobArgument $argument,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * stops a running job
     *
     * no step of it starts any longer, and the process that performs it ends it
     * after the step under way. a job that is not running stays as it is
     *
     * ## OPTIONS
     *
     * <job>
     * : the id of the job
     *
     * ## EXIT STATUS
     *
     * * 0: the job is stopped, or was not running: the line above tells
     *   where it stands
     * * 1: no job has the id, the id is no positive integer,
     *   the job could not be written, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia job stop 12
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $jobId = $this->argument->id($args[0] ?? '');

        try {
            $job = ($this->stop)()($jobId);
        } catch (NotFoundException|DatabaseException $exception) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->console->success(
            sprintf('job %d is %s', $job->id->value, $job->state->value),
        );
    }
}
