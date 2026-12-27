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
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites\ConclusionOption;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteArgument;

/**
 * `wp mihratsiia migration run list`
 */
final readonly class ListRuns implements Tabular
{
    /**
     * @param Closure(): RunReader $runReader
     */
    public function __construct(
        private Closure $runReader,
        private RunRows $rows,
        private JobArgument $jobArgument,
        private SiteArgument $siteArgument,
        private ConclusionOption $conclusionOption,
        private QueryOptions $queryOptions,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): RunRows
    {
        return $this->rows;
    }

    /**
     * lists the runs the history keeps
     *
     * the latest come first unless `--sort` says otherwise: a field sorts
     * descending where it starts with `-`. `--conclusion` names `none`
     * for a run that did not finish, which came to nothing,
     * and `error,warning` lists the runs with a problem
     *
     * ## OPTIONS
     *
     * [--job=<id>]
     * : the runs of one job
     *
     * [--site=<id>]
     * : the runs a process of one site executed
     *
     * [--conclusion=<conclusions>]
     * : comma-separated conclusions: success, warning, error, none
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id` alone
     * ---
     * default: -id
     * ---
     *
     * [--offset=<offset>]
     * : how many runs to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many runs to list at most, all of them where it is not given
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
     *   - count
     * ---
     *
     * ## AVAILABLE FIELDS
     *
     * each row is one run, with these fields:
     *
     * ## EXIT STATUS
     *
     * * 0: the runs were listed
     * * 1: an id is no positive integer, a conclusion is none of those above,
     *   `--sort` names a field the runs are not sorted on,
     *   `--offset` or `--number` is no whole number,
     *   `--field` or `--fields` names a field the rows do not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration run list
     *     wp mihratsiia migration run list --site=3 --format=json
     *     wp mihratsiia migration run list --job=12 --conclusion=error,warning
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options     = new Options($assocArgs, $this->console);
        $job         = $options->text('job');
        $site        = $options->text('site');
        $conclusions = $this->conclusionOption->conclusions($options);
        $query       = new Query(
            null === $conclusions ? null : RunFields::concluded($conclusions),
            $this->queryOptions->orders($options->text('sort') ?? '-id'),
            $options->window(),
        );

        try {
            $runs = ($this->runReader)()->page(
                null === $job ? null : $this->jobArgument->id($job),
                null === $site ? null : $this->siteArgument->id($site),
                $query,
            )->items;
            $this->console->items(
                $options->output(),
                $this->rows()->of($runs),
                array_keys($this->rows()->fields()),
            );
        } catch (DatabaseException|LockUnavailableException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }
}
