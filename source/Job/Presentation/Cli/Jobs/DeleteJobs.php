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
use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Domain\Deletion\DeletionRefusedException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia job delete`
 */
final readonly class DeleteJobs
{
    /**
     * @param Closure(): Delete $delete
     */
    public function __construct(
        private Closure $delete,
        private JobArgument $argument,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * deletes jobs, all of them or none, with what each module keeps of them
     *
     * a job goes with the sites it reached and what every module keeps of it,
     * as the runs it asked for; no job is deleted but by hand. a job stays
     * while a step of it may still write: while a process performs it,
     * and for a while after its latest activity;
     * and while a module still needs what it keeps of the job.
     * every reason a job stays is told
     *
     * ## OPTIONS
     *
     * <job>...
     * : the ids of the jobs
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * [--yes]
     * : answer yes to the confirmation
     *
     * ## EXIT STATUS
     *
     * * 0: the jobs were deleted, or the confirmation was declined
     * * 1: a job stays, an id is no positive integer,
     *   the lock is held elsewhere, the history could not be written,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia job delete 12
     *     wp mihratsiia job delete 12 13 14 --yes
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $jobIds  = array_map($this->argument->id(...), $args);
        $limits  = new Limits($options->lockWaitSeconds());

        $this->console->confirm(
            sprintf(
                'delete job(s) %s, with the sites each reached and what every module keeps of it?',
                implode(', ', array_unique(array_map(
                    static fn(JobId $jobId): int => $jobId->value,
                    $jobIds,
                ))),
            ),
            isConfirmed: $options->isConfirmed(),
        );

        try {
            $deleted = ($this->delete)()($jobIds, $limits);
        } catch (DeletionRefusedException $exception) {
            foreach ($exception->reasons as $reason) {
                $this->console->log($this->printer->reason($reason));
            }

            $this->console->fail('none of the jobs was deleted');
        } catch (
            LockHeldException
            |LockUnavailableException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->console->success(sprintf('%d job(s) deleted', count($deleted)));
    }
}
