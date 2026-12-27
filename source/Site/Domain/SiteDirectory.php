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

namespace Polunich\Mihratsiia\Core\Site\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the sites of the network this process serves, each with its address,
 * those wordpress blocks among them (`Site::isBlocked()`), found by a query
 * over the fields the platform and the modules give (`Fields`).
 * a site of another network is none of them, as one that does not exist.
 * the id of the site ends every order, so the order is total
 */
interface SiteDirectory
{
    /**
     * @return Page<Site> the sites of the window, and how many the filter keeps
     *                    where they were asked to be counted
     *
     * @throws DatabaseException
     */
    public function find(Query $query): Page;

    /**
     * the sites of the given ids that the network has
     *
     * @param list<SiteId> $siteIds
     *
     * @return array<int, Site> by the value of the id, in id order
     *
     * @throws DatabaseException
     */
    public function load(array $siteIds): array;

    /**
     * @throws DatabaseException
     */
    public function count(?Filter $filter): int;

    /**
     * how many sites each filter keeps, by the key of the filter,
     * null keeping every site: each number is the one `count()` gives
     * for its filter, all read in one pass over the sites
     *
     * @template K of array-key
     *
     * @param array<K, Filter|null> $filters
     *
     * @return array<K, int>
     *
     * @throws DatabaseException
     */
    public function countEach(array $filters): array;

    /**
     * the lowest site id above the given one, of all where none is given,
     * that the filter keeps, null where none is left,
     * so a walk by id skips a site deleted meanwhile and reaches one created
     *
     * @throws DatabaseException
     */
    public function nextAfter(?SiteId $siteId, ?Filter $filter): ?SiteId;
}
