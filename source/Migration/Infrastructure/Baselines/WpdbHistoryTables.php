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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Baselines;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryRow;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTables;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\SiteTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;

/**
 * @internal the history tables in the database of wordpress.
 *           a table that is not there holds no row: a runner makes its table
 *           when it first runs, on the sites it ran on alone.
 *           one table is asked for itself, in one statement.
 *           the tables of every site are found in the list of tables,
 *           in one statement, and a set number of them is read by one
 *           (`SiteTables`);
 *           where the list may leave a table out (`SiteTables::listed()`),
 *           each site it does not show is asked by a statement of its own.
 *           the names asked for stand once in a statement, over the rows
 *           of its tables: a history table has no key on the name,
 *           so the server reads it whole wherever the names stand
 */
final readonly class WpdbHistoryTables implements HistoryTables
{
    /**
     * what a `DATETIME` column gives, without the fraction of a second
     */
    private const string TIME_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private Connection $connection,
        private SiteTables $siteTables,
        private CoreTables $coreTables,
        private Networks $networks,
        private Sites $sites,
    ) {}

    #[Override]
    public function rows(
        HistoryTable $table,
        array $names,
        SiteId $siteId,
    ): array {
        if ([] === $names) {
            return [];
        }

        if (TargetKind::Site !== $table->targetKind) {
            return $this->rowsOfTable(
                $this->aboveSites($table),
                self::named($names),
            );
        }

        if (! $this->networks->servesNetworkOf($siteId)) {
            return [];
        }

        return $this->rowsOfTable(
            $this->ofSite($table, $siteId),
            self::named($names),
        );
    }

    #[Override]
    public function rowsOfNetwork(HistoryTable $table, array $names): iterable
    {
        if ([] === $names) {
            return;
        }

        if (TargetKind::Site !== $table->targetKind) {
            yield $this->rowsOfTable(
                $this->aboveSites($table),
                self::named($names),
            );

            return;
        }

        yield from $this->rowsOfSites($table, self::named($names));
    }

    /**
     * @return iterable<list<HistoryRow>>
     *
     * @throws DatabaseException
     */
    private function rowsOfSites(HistoryTable $table, Fragment $named): iterable
    {
        $siteIds    = $this->siteIds();
        $listed     = $this->siteTables->listed($table->name);
        $selections = [];

        foreach ($siteIds as $siteId) {
            $selection = $this->ofSite($table, $siteId);
            $tableName = $this->connection->siteTableName(
                $siteId,
                $table->name,
            );

            if ($listed->has($tableName)) {
                $selections[] = $selection;
            } elseif (! $listed->isWhole) {
                yield $this->rowsOfTable($selection, $named);
            }
        }

        foreach (
            $this->siteTables->rowsInParts($selections, $named) as $rows
        ) {
            yield self::historyRows($rows);
        }
    }

    /**
     * the rows of one table, none where the table is not there
     *
     * @return list<HistoryRow>
     *
     * @throws DatabaseException
     */
    private function rowsOfTable(Fragment $selection, Fragment $named): array
    {
        return self::historyRows(
            $this->siteTables->rowsWhereTableExists($selection, $named) ?? [],
        );
    }

    /**
     * @param non-empty-list<string> $names
     */
    private static function named(array $names): Fragment
    {
        return new Fragment(
            '`name` IN (' . Connection::placeholders($names) . ')',
            $names,
        );
    }

    private function aboveSites(HistoryTable $table): Fragment
    {
        return self::selection(
            $table,
            $this->connection->tableName($table->name),
            null,
        );
    }

    private function ofSite(HistoryTable $table, SiteId $siteId): Fragment
    {
        return self::selection(
            $table,
            $this->connection->siteTableName($siteId, $table->name),
            $siteId,
        );
    }

    /**
     * the sites of the network, those wordpress blocks among them
     *
     * @return list<SiteId>
     *
     * @throws DatabaseException
     */
    private function siteIds(): array
    {
        $table = $this->coreTables->sites();

        if (null === $table) {
            return [$this->sites->servedId()];
        }

        return array_map(
            static fn(Row $row): SiteId
                => new SiteId($row->integer('blog_id')),
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT `blog_id` FROM %i WHERE `site_id` = %d',
                [$table, $this->networks->servedId()->value],
            ))),
        );
    }

    /**
     * the rows of one table, each with the site the table is of,
     * 0 where it is of none
     */
    private static function selection(
        HistoryTable $table,
        string $tableName,
        ?SiteId $siteId,
    ): Fragment {
        if (null === $table->timeColumn) {
            return new Fragment(
                '(SELECT %d AS `site_id`, %i AS `name`, NULL AS `time`'
                    . ' FROM %i)',
                [$siteId->value ?? 0, $table->nameColumn, $tableName],
            );
        }

        return new Fragment(
            '(SELECT %d AS `site_id`, %i AS `name`, %i AS `time` FROM %i)',
            [
                $siteId->value ?? 0,
                $table->nameColumn,
                $table->timeColumn,
                $tableName,
            ],
        );
    }

    /**
     * @param list<Row> $rows
     *
     * @return list<HistoryRow>
     */
    private static function historyRows(array $rows): array
    {
        return array_map(self::historyRow(...), $rows);
    }

    private static function historyRow(Row $row): HistoryRow
    {
        $siteId = $row->integer('site_id');

        return new HistoryRow(
            0 === $siteId ? null : new SiteId($siteId),
            $row->text('name'),
            self::time($row->nullableText('time')),
        );
    }

    /**
     * a runner writes the time of the process, which is UTC under wordpress.
     * a column that holds no moment tells none: null,
     * the zero date a column without a value defaults to,
     * or a day the calendar does not have, which a lenient server keeps
     */
    private static function time(?string $text): ?DateTimeImmutable
    {
        if (null === $text) {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat(
            self::TIME_FORMAT,
            $text,
            new DateTimeZone('UTC'),
        );

        return false !== $time && $time->format(self::TIME_FORMAT) === $text
            ? $time
            : null;
    }
}
