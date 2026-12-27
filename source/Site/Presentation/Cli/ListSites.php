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

namespace Polunich\Mihratsiia\Core\Site\Presentation\Cli;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Presentation\Profile;

/**
 * `wp mihratsiia site list`
 */
final readonly class ListSites implements Tabular
{
    /**
     * @param Closure(): SiteDirectory $siteDirectory
     */
    public function __construct(
        private Closure $siteDirectory,
        private QueryOptions $queryOptions,
        private SiteRows $rows,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): SiteRows
    {
        return $this->rows;
    }

    /**
     * lists the sites of the network, with what each module keeps of a site
     *
     * the sites WordPress blocks, archived, spam or deleted, are among them,
     * though `--all-sites` of the other commands leaves them out:
     * `{"isBlocked": {"@eq": false}}` keeps those it covers
     *
     * `--filter` and `--sort` read a query as the sites list of the REST API
     * does. a filter is JSON: fields with their operators,
     * as `{"url": {"@containsi": "shop"}}` or `{"id": {"@in": [2, 3]}}`;
     * `@and` and `@or` over a list of such objects, `@not` over one.
     * a sort names fields, comma-separated, each descending where it starts
     * with `-`, as `-url`; the id ends every order. a field a module adds
     * below a site is filtered on in the object of the relationship
     * it is named by, and sorted on by its path, `<relationship>.<field>`
     *
     * ## OPTIONS
     *
     * [--filter=<filter>]
     * : the sites to list, as JSON
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated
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
     * each row is one site, with these fields, then those each module adds:
     *
     * ## EXIT STATUS
     *
     * * 0: the sites were listed
     * * 1: `--filter` is no JSON or names a field or an operator the sites
     *   do not open, `--sort` names a field the sites are not sorted on,
     *   `--offset` or `--number` is no whole number, `--field` or `--fields`
     *   names a field the rows do not have, the sites could not be read,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia site list
     *     wp mihratsiia site list --filter='{"url": {"@containsi": "shop"}}'
     *     wp mihratsiia site list --filter='{"isArchived": {"@eq": true}}'
     *     wp mihratsiia site list --sort=-url --offset=100 --number=100
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $query   = new Query(
            $this->queryOptions->filter($options->text('filter')),
            $this->queryOptions->orders($options->text('sort')),
            $options->window(),
        );

        try {
            $sites = ($this->siteDirectory)()->find($query)->items;
            $this->console->items(
                $options->output(),
                $this->rows()->of(Profile::primed($sites)),
                array_keys($this->rows()->fields()),
            );
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }
}
