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
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;

/**
 * @internal options of several sites, read from the tables of the sites
 *           in one statement. `get_blog_option()` switches to each site
 *           and loads every option the site loads by itself, which a read
 *           of many sites cannot afford. the values are given as the tables
 *           hold them: no filter of an option runs, as the code that adds
 *           one is that of the site of the process, not of the site read
 */
final class SiteOptions
{
    /**
     * how many tables one statement names. a statement opens every table
     * it names, and a server keeps a set number of tables open
     * (`table_open_cache`: 2000 by default on mariadb, 4000 on mysql):
     * a hundred takes a twentieth of the smaller, so a read pushes little
     * of what other requests use out of it
     */
    private const int TABLES_PER_STATEMENT = 100;

    /**
     * whether the tables are read one statement each: an installation may keep
     * the tables of its sites on several servers, and a statement
     * over tables of two of them fails. once one failed, the process
     * sends no other
     */
    private bool $readsEachTableApart = false;

    public function __construct(
        private readonly Connection $connection,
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
        $values = [];

        foreach (
            array_chunk($siteIds, self::TABLES_PER_STATEMENT) as $chunk
        ) {
            foreach ($this->rows($chunk, $names) as $row) {
                $values[$row->integer('site_id')][$row->text('option_name')]
                    = maybe_unserialize($row->text('option_value'));
            }
        }

        return $values;
    }

    /**
     * @param list<SiteId> $siteIds
     * @param non-empty-list<string> $names
     *
     * @return list<Row>
     *
     * @throws DatabaseException
     */
    private function rows(array $siteIds, array $names): array
    {
        $selections = [];

        foreach ($siteIds as $siteId) {
            $selections[] = $this->selection($siteId, $names);
        }

        if (! $this->readsEachTableApart) {
            $rows = $this->connection->attempted(
                $this->connection->prepare(
                    Fragment::joined(' UNION ALL ', ...$selections),
                ),
            );

            if (null !== $rows) {
                return $rows;
            }

            $this->readsEachTableApart = true;
        }

        $rows = [];

        foreach ($selections as $selection) {
            array_push(
                $rows,
                ...$this->connection->rows(
                    $this->connection->prepare($selection),
                ),
            );
        }

        return $rows;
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
