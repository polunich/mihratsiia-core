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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Baselines;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * @internal the history tables of the installation, as the network
 *           of the process reads them. a table that is not there
 *           holds no row. a row may name a migration that differs
 *           from the one asked for in what the database takes for equal,
 *           as the case of a letter
 */
interface HistoryTables
{
    /**
     * the rows of one table that name one of the migrations:
     * the table above the sites, or, where each site has a table of its own,
     * that of the site, which holds none for a site of another network
     *
     * @param list<string> $names the names of the migrations;
     *                            none asks for nothing
     * @param SiteId $siteId the site whose table is read
     *                       where each site has one
     *
     * @return list<HistoryRow> in no order
     *
     * @throws DatabaseException
     */
    public function rows(
        HistoryTable $table,
        array $names,
        SiteId $siteId,
    ): array;

    /**
     * every row that names one of the migrations: those of the table
     * above the sites, or, where each site has a table of its own,
     * of every site of the network that has one. the rows come a part
     * at a time, read as the parts are walked, so that those of a large
     * network are never held together; those of one table come in one part
     *
     * @param list<string> $names the names of the migrations;
     *                            none asks for nothing
     *
     * @return iterable<list<HistoryRow>> the parts, in no order,
     *                                    to be walked once
     *
     * @throws DatabaseException as the parts are walked
     */
    public function rowsOfNetwork(HistoryTable $table, array $names): iterable;
}
