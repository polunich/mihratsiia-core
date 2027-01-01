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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;

/**
 * @internal the tables of several sites, a set number of them
 *           read by one statement: a selection for each table,
 *           of the same columns, joined by `UNION ALL`
 */
final class SiteTables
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
     * the tables of that name under the prefixes of the sites
     * that `information_schema.TABLES` lists,
     * read in one statement whatever the number of the sites.
     * one may be no table of a site:
     * only what `Connection::siteTableName()` gives for a site is that site's.
     * the list leaves out the tables of another server.
     * which letters outside ASCII are one to a server that takes a name
     * in any letters is known to that server alone,
     * so the list is whole for no such name there
     *
     * @param string $name the name without the prefix
     *
     * @throws DatabaseException
     */
    public function listed(string $name): ListedTables
    {
        $foldsCase = '0' !== $this->connection->value(
            'SELECT @@lower_case_table_names',
        );

        $rows = $this->connection->rows($this->connection->prepare(
            new Fragment(
                'SELECT `TABLE_NAME` AS `name`'
                    . ' FROM `information_schema`.`TABLES`'
                    . ' WHERE `TABLE_SCHEMA` = DATABASE()'
                    . ' AND `TABLE_NAME` LIKE %s AND `TABLE_NAME` LIKE %s',
                [
                    $this->connection->startingWith(
                        $this->connection->tableName(''),
                    ),
                    $this->connection->endingWith($name),
                ],
            ),
        ));

        return new ListedTables(
            array_map(
                static fn(Row $row): string => $row->text('name'),
                $rows,
            ),
            foldsCase: $foldsCase,
            isWhole: $this->connection->hasOneServer()
                && (! $foldsCase || self::isAscii($name)),
        );
    }

    /**
     * @param list<Fragment> $selections a `SELECT` in parentheses
     *                                   for each table
     * @param Fragment|null $condition what the rows read are kept by,
     *                                 over the columns the selections name;
     *                                 null to keep every row
     *
     * @return list<Row> in no order
     *
     * @throws DatabaseException
     */
    public function rows(array $selections, ?Fragment $condition = null): array
    {
        $rows = [];

        foreach ($this->rowsInParts($selections, $condition) as $part) {
            array_push($rows, ...$part);
        }

        return $rows;
    }

    /**
     * the same rows, those of the tables of one statement at a time,
     * read as the parts are walked: the rows of many sites
     * are never held together
     *
     * @param list<Fragment> $selections
     *
     * @return iterable<list<Row>> to be walked once
     *
     * @throws DatabaseException as the parts are walked
     */
    public function rowsInParts(
        array $selections,
        ?Fragment $condition = null,
    ): iterable {
        foreach (
            array_chunk($selections, self::TABLES_PER_STATEMENT) as $chunk
        ) {
            yield $this->rowsOf($chunk, $condition);
        }
    }

    /**
     * the rows of one selection whose table may not be there,
     * as that of a site the list of tables may leave out (`listed()`)
     *
     * @return list<Row>|null null where the server holds no such table
     *
     * @throws DatabaseException where the read fails otherwise
     */
    public function rowsWhereTableExists(
        Fragment $selection,
        ?Fragment $condition = null,
    ): ?array {
        return $this->connection->rowsWhereTableExists(
            $this->connection->prepare(
                self::statement($selection, $condition),
            ),
        );
    }

    /**
     * @param non-empty-list<Fragment> $selections
     *
     * @return list<Row>
     *
     * @throws DatabaseException
     */
    private function rowsOf(array $selections, ?Fragment $condition): array
    {
        if (! $this->readsEachTableApart) {
            $rows = $this->connection->attempted(
                $this->connection->prepare(self::statement(
                    Fragment::joined(' UNION ALL ', ...$selections),
                    $condition,
                )),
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
                    $this->connection->prepare(
                        self::statement($selection, $condition),
                    ),
                ),
            );
        }

        return $rows;
    }

    private static function isAscii(string $name): bool
    {
        return 1 === preg_match('/^[\x00-\x7F]*$/D', $name);
    }

    /**
     * the condition stands once in a statement, outside the selections,
     * so the statement grows with the tables alone
     */
    private static function statement(
        Fragment $selections,
        ?Fragment $condition,
    ): Fragment {
        if (null === $condition) {
            return $selections;
        }

        return Fragment::joined(
            '',
            'SELECT * FROM (',
            $selections,
            ') AS `site_rows` WHERE ',
            $condition,
        );
    }
}
