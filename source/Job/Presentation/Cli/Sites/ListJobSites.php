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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteFields;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia job site list`
 */
final readonly class ListJobSites implements Tabular
{
    /**
     * @param Closure(): Reader $reader
     */
    public function __construct(
        private Closure $reader,
        private JobSiteRows $rows,
        private JobArgument $argument,
        private ConclusionOption $conclusionOption,
        private QueryOptions $queryOptions,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): JobSiteRows
    {
        return $this->rows;
    }

    /**
     * lists the sites a job reached and what it came to on each
     *
     * the sites come in the order the job claimed them unless `--sort` says
     * otherwise: a field sorts descending where it starts with `-`,
     * as `-conclusion`.
     * `--conclusion` names `none` for a site whose first call runs,
     * which came to nothing yet,
     * and `error,warning` lists the sites with a problem
     *
     * ## OPTIONS
     *
     * <job>
     * : the id of the job
     *
     * [--conclusion=<conclusions>]
     * : comma-separated conclusions: success, warning, error, none
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id`, `conclusion`
     * ---
     * default: id
     * ---
     *
     * [--offset=<offset>]
     * : how many sites to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many sites to list at most, all of them where it is not given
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
     * each row is one site the job reached, with these fields, then those
     * each module adds:
     *
     * ## EXIT STATUS
     *
     * * 0: the sites were listed
     * * 1: no job has the id, the id is no positive integer,
     *   a conclusion is none of those above, `--sort` names a field
     *   the sites are not sorted on,
     *   `--offset` or `--number` is no whole number,
     *   `--field` or `--fields` names a field the rows do not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia job site list 12
     *     wp mihratsiia job site list 12 --conclusion=error,warning
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options     = new Options($assocArgs, $this->console);
        $jobId       = $this->argument->id($args[0] ?? '');
        $conclusions = $this->conclusionOption->conclusions($options);
        $query       = new Query(
            null === $conclusions
                ? null
                : JobSiteFields::concluded($conclusions),
            $this->queryOptions->orders($options->text('sort')),
            $options->window(),
        );

        try {
            $sites = $this->sites($jobId, $query);
            $this->console->items(
                $options->output(),
                $this->rows()->of($sites),
                array_keys($this->rows()->fields()),
            );
        } catch (DatabaseException|LockUnavailableException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    /**
     * @return list<JobSite>
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function sites(JobId $jobId, Query $query): array
    {
        $reader = ($this->reader)();

        if (null === $reader->find($jobId)) {
            $this->console->fail(sprintf('job %d was not found', $jobId->value));
        }

        return $reader->sitesOf($jobId, $query)->items;
    }
}
