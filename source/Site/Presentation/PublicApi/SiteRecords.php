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

namespace Polunich\Mihratsiia\Core\Site\Presentation\PublicApi;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Presentation\Profile;

/**
 * @internal the sites as the entry point of the core hands them to code
 *           outside it, read by the query the sites list of the REST API
 *           takes (`QueryParser`): the filter decoded from JSON to arrays,
 *           and the fields to sort on
 */
final readonly class SiteRecords
{
    private QueryParser $parser;

    public function __construct(
        private SiteDirectory $directory,
        Fields $fields,
    ) {
        $this->parser = QueryParser::forArguments($fields, 'sites');
    }

    /**
     * @param array<string, mixed>|null $filter
     * @param list<string> $sort
     *
     * @return Page<SiteRecord> the sites of the window, counted whole
     *
     * @throws InvalidArgumentException when the filter names a field
     *                                  or an operator the sites do not open,
     *                                  the sort names a field
     *                                  they are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws DatabaseException
     */
    public function page(
        ?array $filter,
        array $sort,
        int $offset,
        ?int $limit,
    ): Page {
        $page = $this->directory->find(new Query(
            null === $filter ? null : $this->parser->filter($filter),
            $this->parser->orders($sort),
            new Window($offset, $limit),
            isTotalCountRequested: true,
        ));

        Profile::primed($page->items);

        return $page->map(SiteRecord::of(...));
    }

    /**
     * the site of the id, null where the network has none
     *
     * @throws InvalidArgumentException when the id is below 1
     * @throws DatabaseException
     */
    public function find(int $siteId): ?SiteRecord
    {
        $site = $this->directory->load([new SiteId($siteId)])[$siteId] ?? null;

        return null === $site ? null : SiteRecord::of($site);
    }
}
