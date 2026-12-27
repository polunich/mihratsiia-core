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
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia job get`
 */
final readonly class GetJob implements Tabular
{
    /**
     * @param Closure(): Reader $reader
     */
    public function __construct(
        private Closure $reader,
        private JobRows $rows,
        private JobArgument $argument,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): JobRows
    {
        return $this->rows;
    }

    /**
     * shows one job
     *
     * ## OPTIONS
     *
     * <job>
     * : the id of the job
     *
     * [--field=<field>]
     * : the one field to print, its value alone for each row
     *
     * [--fields=<fields>]
     * : the fields to print, comma-separated; every field where not given
     *
     * [--format=<format>]
     * : render output in a particular format
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     * ---
     *
     * ## AVAILABLE FIELDS
     *
     * the one row is the job, with the fields `wp mihratsiia job list`
     * gives a job:
     *
     * ## EXIT STATUS
     *
     * * 0: the job was shown
     * * 1: no job has the id, the id is no positive integer,
     *   `--field` or `--fields` names a field the row does not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia job get 12
     *     wp mihratsiia job get 12 --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $jobId   = $this->argument->id($args[0] ?? '');

        try {
            $view = $this->view($jobId);
            $this->console->items(
                $options->output(),
                $this->rows()->of([$view]),
                array_keys($this->rows()->fields()),
            );
        } catch (DatabaseException|LockUnavailableException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function view(JobId $jobId): View
    {
        $view = ($this->reader)()->find($jobId);

        if (! $view instanceof View) {
            $this->console->fail(sprintf('job %d was not found', $jobId->value));
        }

        return $view;
    }
}
