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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\SiteTables;

/**
 * @internal options of several sites, read from the tables of the sites,
 *           a set number of them by one statement (`SiteTables`).
 *           `get_blog_option()` switches to each site
 *           and loads every option the site loads by itself, which a read
 *           of many sites cannot afford. the values are given as the tables
 *           hold them: no filter of an option runs, as the code that adds
 *           one is that of the site of the process, not of the site read
 */
final readonly class SiteOptions
{
    public function __construct(
        private Connection $connection,
        private SiteTables $siteTables,
    ) {}

    /**
     * @param list<SiteId> $siteIds sites of the installation
     * @param non-empty-list<string> $names
     *
     * @return array<int, array<string, mixed>> by site id, then by name:
     *                                          each option named
     *                                          that the site holds
     *
     * @throws DatabaseException
     */
    public function values(array $siteIds, array $names): array
    {
        $selections = array_map(
            fn(SiteId $siteId): Fragment => $this->selection($siteId, $names),
            $siteIds,
        );
        $values = [];

        foreach ($this->siteTables->rows($selections) as $row) {
            $values[$row->integer('site_id')][$row->text('option_name')]
                = maybe_unserialize($row->text('option_value'));
        }

        return $values;
    }

    /**
     * @param non-empty-list<string> $names
     */
    private function selection(SiteId $siteId, array $names): Fragment
    {
        return new Fragment(
            '(SELECT %d AS `site_id`, `option_name`, `option_value` FROM %i'
            . ' WHERE `option_name` IN ('
                . Connection::placeholders($names)
            . '))',
            [
                $siteId->value,
                $this->connection->siteTableName($siteId, 'options'),
                ...$names,
            ],
        );
    }
}
