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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\NetworkScope;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;
use Polunich\Mihratsiia\Core\Site\Infrastructure\FieldSource;

/**
 * what a process of each site found when it last checked it, one row per site,
 * so the network reads every site in one query (`StatusSummary`).
 * the row counts the checks of its site that began (`begun_check_count`)
 * and keeps the number of the one it holds (`check_number`),
 * so of two checks of a site the one that began later stays,
 * whichever is written last.
 * it keeps when the plugins or the theme of the site changed last
 * (`change_time`) and when the process of the check began to load them
 * (`load_time`). both are moments of the clock of the database,
 * to the microsecond, and a process tells how long ago it began,
 * so the servers of a site need no common time.
 * and it keeps the network the check was made in (`network_id`),
 * whose plugins the site loaded.
 * a row with neither a check nor a reason no process could be asked
 * is no summary, and no read gives it.
 * a check that begins creates the schema of the ledger where it is missing;
 * a read or a removal finds nothing
 */
final readonly class WpdbStatusSummaries implements StatusSummaries
{
    public const string NAME = 'mihratsiia_migration_status_summaries';

    /**
     * @param UnitOfWork $unitOfWork the one of the process, in which a check
     *                               that begins reads the number it counted
     */
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private UnitOfWork $unitOfWork,
        private CoreTables $coreTables,
        private Sites $sites,
        private Networks $networks,
        private NetworkScope $networkScope,
    ) {}

    /**
     * the alias of the table where a query of sites joins it (`fieldSource()`)
     */
    private const string ALIAS = 'migration_status_summary';

    /**
     * the table as the schema of the ledger creates it.
     * what a check found is there whole or not at all:
     * a row without it is of a site no check of which ended.
     * by the key `check_time` the oldest check and the checks made
     * since a moment are read, so neither reads a summary of every site
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`site_id` bigint(20) unsigned NOT NULL,'
            . ' `network_id` bigint(20) unsigned DEFAULT NULL,'
            . ' `outstanding_count` int(10) unsigned DEFAULT NULL,'
            . ' `failed_count` int(10) unsigned DEFAULT NULL,'
            . ' `invalid_count` int(10) unsigned DEFAULT NULL,'
            . ' `refusal_count` int(10) unsigned DEFAULT NULL,'
            . ' `check_time` datetime DEFAULT NULL,'
            . ' `error` text DEFAULT NULL,'
            . ' `begun_check_count` int(10) unsigned NOT NULL DEFAULT 0,'
            . ' `check_number` int(10) unsigned DEFAULT NULL,'
            . ' `load_time` datetime(6) DEFAULT NULL,'
            . ' `change_time` datetime(6) DEFAULT NULL,'
            . ' PRIMARY KEY (`site_id`),'
            . ' KEY `check_time` (`check_time`),'
            . ' CONSTRAINT %i CHECK ('
            . '(`check_time` IS NULL AND `network_id` IS NULL'
            . ' AND `outstanding_count` IS NULL AND `failed_count` IS NULL'
            . ' AND `invalid_count` IS NULL AND `refusal_count` IS NULL'
            . ' AND `check_number` IS NULL AND `load_time` IS NULL)'
            . ' OR (`check_time` IS NOT NULL AND `network_id` IS NOT NULL'
            . ' AND `outstanding_count` IS NOT NULL'
            . ' AND `failed_count` IS NOT NULL AND `invalid_count` IS NOT NULL'
            . ' AND `refusal_count` IS NOT NULL'
            . ' AND `check_number` IS NOT NULL AND `load_time` IS NOT NULL)),'
            . ' CONSTRAINT %i CHECK (`error` IS NULL OR JSON_VALID(`error`))'
            . ')',
            [
                $connection->checkName('mihratsiia_status_summary_check'),
                $connection->checkName('mihratsiia_status_summary_error'),
            ],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function isCreated(): bool
    {
        return $this->schema->bringUpForReading();
    }

    #[Override]
    public function beginCheck(SiteId $siteId): int
    {
        $this->schema->ensure();

        return $this->unitOfWork->run(fn(): int => $this->countCheck($siteId));
    }

    /**
     * the number kept grows with each check kept, so the statement changes
     * the row exactly where it keeps the check
     */
    #[Override]
    public function record(
        StatusSummary $summary,
        int $checkNumber,
        int $codeAgeMicroseconds,
    ): bool {
        if (! $this->schema->bringUpForReading()) {
            return false;
        }

        $changed = $this->connection->write(
            $this->connection->prepare(new Fragment(
                'UPDATE %i SET `network_id` = %d,'
                . ' `outstanding_count` = %d, `failed_count` = %d,'
                . ' `invalid_count` = %d, `refusal_count` = %d,'
                . ' `check_time` = %s, `error` = NULL,'
                . ' `check_number` = %d,'
                . ' `load_time` = UTC_TIMESTAMP(6)'
                    . ' - INTERVAL %d MICROSECOND'
                . ' WHERE `site_id` = %d'
                . ' AND (`check_number` IS NULL OR `check_number` < %d)',
                [
                    $this->name(),
                    $this->networks->servedId()->value,
                    (int) $summary->outstandingCount,
                    (int) $summary->failedCount,
                    (int) $summary->invalidCount,
                    (int) $summary->refusalCount,
                    $summary->checkTime,
                    $checkNumber,
                    $codeAgeMicroseconds,
                    $summary->siteId->value,
                    $checkNumber,
                ],
            )),
        );

        return 1 === $changed;
    }

    #[Override]
    public function recordError(SiteId $siteId, Reason $error): void
    {
        $this->schema->ensure();

        $error = JsonColumn::encodedReason($error, Column::TEXT_CAPACITY_BYTES);

        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`site_id`, `error`) VALUES (%d,'
                . ' %s) ON DUPLICATE KEY UPDATE `error` = %s',
            [$this->name(), $siteId->value, $error, $error],
        )));
    }

    /**
     * a site without a row gets one: its first check may be under way
     * in a process that loaded the code before the change
     */
    #[Override]
    public function markChanged(SiteId $siteId): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`site_id`, `change_time`)'
                . ' VALUES (%d, UTC_TIMESTAMP(6))'
                . ' ON DUPLICATE KEY UPDATE'
                . ' `change_time` = UTC_TIMESTAMP(6)',
            [$this->name(), $siteId->value],
        )));
    }

    #[Override]
    public function markEveryChanged(NetworkId $networkId): void
    {
        $sites = $this->coreTables->sites();

        if (null === $sites) {
            $this->markChanged($this->sites->servedId());

            return;
        }

        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`site_id`, `change_time`)'
                . ' SELECT `site`.`blog_id`, UTC_TIMESTAMP(6)'
                . ' FROM %i AS `site` WHERE `site`.`site_id` = %d'
                . ' ON DUPLICATE KEY UPDATE'
                . ' `change_time` = UTC_TIMESTAMP(6)',
            [$this->name(), $sites, $networkId->value],
        )));
    }

    #[Override]
    public function all(): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return $this->selected($this->networkScope->ofSite('`site_id`'));
    }

    #[Override]
    public function load(array $siteIds): array
    {
        if ([] === $siteIds || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values = array_map(
            static fn(SiteId $siteId): int => $siteId->value,
            $siteIds,
        );

        return $this->selected(new Fragment(
            '`site_id` IN (' . Connection::placeholders($values) . ')',
            $values,
        ));
    }

    #[Override]
    public function oldestCheckTime(): ?DateTimeImmutable
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        $row = $this->connection->rows($this->connection->prepare(
            Fragment::joined(
                ' ',
                new Fragment(
                    'SELECT `check_time` FROM %i'
                        . ' WHERE `check_time` IS NOT NULL AND',
                    [$this->name()],
                ),
                $this->networkScope->ofSite('`site_id`'),
                'ORDER BY `check_time` LIMIT 1',
            ),
        ))[0] ?? null;

        if (null === $row) {
            return null;
        }

        return Row::read(
            self::NAME,
            static fn(): DateTimeImmutable => $row->moment('check_time'),
        );
    }

    /**
     * where the fields of the summary come from in a query of sites
     * (`StatusSummaryFields`): the table joined to the sites by their id,
     * so a site never checked has null in every column; a row of nulls stands
     * for the table until the schema of the ledger creates it
     */
    public function fieldSource(): FieldSource
    {
        return new FieldSource(
            StatusSummaryFields::PATH,
            $this->join(...),
            [
                StatusSummaryFields::id()->name => '`' . self::ALIAS
                    . '`.`site_id`',
                StatusSummaryFields::outstandingCount()->name => '`'
                    . self::ALIAS
                    . '`.`outstanding_count`',
                StatusSummaryFields::failedCount()->name => '`' . self::ALIAS
                    . '`.`failed_count`',
                StatusSummaryFields::invalidCount()->name => '`' . self::ALIAS
                    . '`.`invalid_count`',
                StatusSummaryFields::refusalCount()->name => '`' . self::ALIAS
                    . '`.`refusal_count`',
                StatusSummaryFields::checkTime()->name => '`' . self::ALIAS
                    . '`.`check_time`',
                StatusSummaryFields::error()->name => '`' . self::ALIAS
                    . '`.`error`',
            ],
        );
    }

    #[Override]
    public function remove(SiteId $siteId): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write(
            $this->connection->prepare(
                new Fragment(
                    'DELETE FROM %i WHERE `site_id` = %d',
                    [$this->name(), $siteId->value],
                ),
            ),
        );
    }

    /**
     * counts the check and reads its number back: the row stays locked
     * until the unit of work ends, so the number read is the one counted
     *
     * @throws DatabaseException
     */
    private function countCheck(SiteId $siteId): int
    {
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`site_id`, `begun_check_count`) VALUES (%d, 1)'
                . ' ON DUPLICATE KEY UPDATE'
                . ' `begun_check_count` = `begun_check_count` + 1',
            [$this->name(), $siteId->value],
        )));

        return (int) $this->connection->value(
            $this->connection->prepare(new Fragment(
                'SELECT `begun_check_count` FROM %i WHERE `site_id` = %d',
                [$this->name(), $siteId->value],
            )),
        );
    }

    /**
     * the join of `fieldSource()`: the table where the schema holds,
     * a row of nulls in its place until the schema of the ledger creates it
     *
     * @throws DatabaseException
     */
    private function join(): Fragment
    {
        if ($this->schema->bringUpForReading()) {
            return new Fragment(
                'LEFT JOIN %i AS `' . self::ALIAS . '` ON `' . self::ALIAS
                    . '`.`site_id` = `site`.`blog_id` AND '
                    . self::holdsSummary('`' . self::ALIAS . '`.'),
                [$this->name()],
            );
        }

        return new Fragment(
            'LEFT JOIN (SELECT NULL AS `site_id`,'
                . ' NULL AS `outstanding_count`,'
                . ' NULL AS `failed_count`, NULL AS `invalid_count`,'
            . ' NULL AS `refusal_count`,'
            . ' NULL AS `check_time`, NULL AS `error`) AS `'
            . self::ALIAS . '` ON 0 = 1',
        );
    }

    /**
     * the condition of a row whose site changed since the process
     * of its check began to load the code: no earlier than that moment,
     * and at any time where the row holds no such moment;
     * or whose site moved to the network from the one of the check
     *
     * @param literal-string $qualifier as `holdsSummary()` takes it
     * @param NetworkId $networkId the network of the sites asked of
     */
    public static function hasSiteChanged(
        string $qualifier,
        NetworkId $networkId,
    ): Fragment {
        return new Fragment(
            '((' . $qualifier . '`change_time` IS NOT NULL AND ('
                . $qualifier . '`load_time` IS NULL OR ' . $qualifier
                . '`change_time` >= ' . $qualifier . '`load_time`))'
                . ' OR (' . $qualifier . '`network_id` IS NOT NULL AND '
                . $qualifier . '`network_id` <> %d))',
            [$networkId->value],
        );
    }

    /**
     * the summaries of the rows that the condition keeps
     *
     * @return array<int, StatusSummary> by the value of the site id
     *
     * @throws DatabaseException
     */
    private function selected(Fragment $condition): array
    {
        return self::bySite($this->connection->rows($this->connection->prepare(
            Fragment::joined(
                ' ',
                'SELECT *,',
                self::hasSiteChanged('', $this->networks->servedId()),
                new Fragment(
                    'AS `has_site_changed` FROM %i WHERE '
                        . self::holdsSummary('') . ' AND',
                    [$this->name()],
                ),
                $condition,
            ),
        )));
    }

    /**
     * the condition of a row that is a summary: it holds a check,
     * or the reason no process of its site could be asked
     *
     * @param literal-string $qualifier what stands before a column
     *                                  where the query names the table,
     *                                  as an alias with its dot
     *
     * @return literal-string
     */
    private static function holdsSummary(string $qualifier): string
    {
        return '(' . $qualifier . '`check_time` IS NOT NULL OR ' . $qualifier
            . '`error` IS NOT NULL)';
    }

    /**
     * @param list<Row> $rows
     *
     * @return array<int, StatusSummary>
     *
     * @throws DatabaseException when the check time of a row holds no moment
     */
    private static function bySite(array $rows): array
    {
        $statuses = [];

        foreach ($rows as $row) {
            $status = self::status($row);

            $statuses[$status->siteId->value] = $status;
        }

        return $statuses;
    }

    /**
     * the summary a row of the table holds
     *
     * @throws DatabaseException when the check time holds no moment,
     *                           or the site id no site
     */
    private static function status(Row $row): StatusSummary
    {
        return Row::read(
            self::NAME,
            static fn(): StatusSummary => self::readStatus($row),
        );
    }

    /**
     * @throws DatabaseException when the check time holds no moment,
     *                           or the error no reason
     */
    private static function readStatus(Row $row): StatusSummary
    {
        return new StatusSummary(
            new SiteId($row->integer('site_id')),
            $row->nullableInteger('outstanding_count'),
            $row->nullableInteger('failed_count'),
            $row->nullableInteger('invalid_count'),
            $row->nullableInteger('refusal_count'),
            $row->nullableMoment('check_time'),
            $row->nullableReason('error'),
            hasSiteChanged: 1 === $row->integer('has_site_changed'),
        );
    }
}
