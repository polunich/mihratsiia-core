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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia migration run get`
 */
final readonly class GetRun implements Tabular
{
    /**
     * @param Closure(): RunReader $runReader
     */
    public function __construct(
        private Closure $runReader,
        private RunRows $rows,
        private RunArgument $argument,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): RunRows
    {
        return $this->rows;
    }

    /**
     * shows one run
     *
     * ## OPTIONS
     *
     * <run>
     * : the id of the run, as status shows it in `run_id`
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
     * the one row is the run, with the fields
     * `wp mihratsiia migration run list` gives a run:
     *
     * ## EXIT STATUS
     *
     * * 0: the run was shown
     * * 1: no run has the id, the id is no positive integer,
     *   `--field` or `--fields` names a field the row does not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration run get 12
     *     wp mihratsiia migration run get 12 --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $runId   = $this->argument->id($args[0] ?? '');

        try {
            $run = $this->run($runId);
            $this->console->items(
                $options->output(),
                $this->rows()->of([$run]),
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
    private function run(RunId $runId): Run
    {
        $run = ($this->runReader)()->find($runId);

        if (null === $run) {
            $this->console->fail(sprintf('run %d was not found', $runId->value));
        }

        return $run;
    }
}
