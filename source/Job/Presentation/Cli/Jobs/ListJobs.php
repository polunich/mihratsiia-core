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
use Polunich\Mihratsiia\Core\Job\Domain\JobFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia job list`
 */
final readonly class ListJobs implements Tabular
{
    /**
     * @param Closure(): Reader $reader
     */
    public function __construct(
        private Closure $reader,
        private JobRows $rows,
        private QueryOptions $queryOptions,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): JobRows
    {
        return $this->rows;
    }

    /**
     * lists the jobs the history keeps
     *
     * the newest come first unless `--sort` says otherwise:
     * a field sorts descending where it starts with `-`, as `-startTime`.
     * `--finished=no` lists those that never finished: the running
     * and the abandoned
     *
     * ## OPTIONS
     *
     * [--finished=<finished>]
     * : `yes` for the jobs that finished alone, `no` for the others
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id`, `startTime`, `finishTime`
     * ---
     * default: -id
     * ---
     *
     * [--offset=<offset>]
     * : how many jobs to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many jobs to list at most, all of them where it is not given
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
     * each row is one job, with these fields, then those each module adds:
     *
     * ## EXIT STATUS
     *
     * * 0: the jobs were listed
     * * 1: `--finished` is neither `yes` nor `no`, `--sort` names a field
     *   the jobs are not sorted on,
     *   `--offset` or `--number` is no whole number,
     *   `--field` or `--fields` names a field the rows do not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia job list
     *     wp mihratsiia job list --finished=no --format=json
     *     wp mihratsiia job list --sort=-finishTime --offset=20 --number=20
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);

        $isFinished = $this->isFinished($options->text('finished'));
        $filter     = null === $isFinished
            ? null
            : JobFields::finished(isFinished: $isFinished);
        $query = new Query(
            $filter,
            $this->queryOptions->orders($options->text('sort') ?? '-id'),
            $options->window(),
        );

        try {
            $views = ($this->reader)()->page($query)->items;
            $this->console->items(
                $options->output(),
                $this->rows()->of($views),
                array_keys($this->rows()->fields()),
            );
        } catch (DatabaseException|LockUnavailableException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    private function isFinished(?string $finished): ?bool
    {
        return match ($finished) {
            null    => null,
            'yes'   => true,
            'no'    => false,
            default => $this->console->fail(
                sprintf(
                    '--finished is "yes" or "no", "%s" given',
                    $finished,
                ),
            ),
        };
    }
}
