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

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Scope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;

/**
 * the ledger as one table of the installation,
 * keyed by extension, migration and target (`Target::kind()` and its `id()`),
 * its names, states and checksums in `Column::IDENTIFIER_CHARSET`,
 * so file names compare case-sensitively as the file system does. the cursor
 * of a batched migration goes in as base64, whose alphabet every charset holds,
 * rather than fitted as text: a cursor changed would resume the migration
 * elsewhere. a save creates the schema of the ledger where it is missing;
 * any other call finds nothing there. a row holding a value no value
 * of the core takes reads as a `DatabaseException`
 */
final readonly class WpdbEntries implements Entries
{
    public const string NAME = 'mihratsiia_migration_ledger';

    private const string COLUMNS
        = '`extension_id`, `migration_name`, `target_kind`, `target_id`,'
        . ' `state`, `checksum`, `run_id`, `start_time`,'
        . ' `finish_time`, `duration_milliseconds`, `error`, `progress`';

    /**
     * @param UnitOfWork $unitOfWork the one of the process, which keeps
     *                               the entries of `saveAll()` all or none
     */
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private UnitOfWork $unitOfWork,
        private TargetScope $targetScope,
    ) {}

    /**
     * the table as the schema of the ledger creates it. `progress`
     * is a `mediumtext`, since the base64 of the longest cursor
     * is past what a `text` holds.
     * the kinds of target sort by name from the widest to the narrowest,
     * so a list by `target_kind` and `target_id` goes from the installation
     * down to the sites. by the key `frozen`, `frozenEntries()` reads
     * one entry for each migration, state, checksum and kind of target,
     * however many targets hold them.
     * the run of the last attempt does not go while an entry names it
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `migration_name` varchar(' . MigrationName::MAXIMUM_LENGTH
            . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_kind` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') ' . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_id` bigint(20) unsigned NOT NULL,'
            . ' `state` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `checksum` char(' . Checksum::LENGTH . ') '
            . Column::IDENTIFIER_CHARSET
            . ' DEFAULT NULL,'
            . ' `run_id` bigint(20) unsigned DEFAULT NULL,'
            . ' `start_time` datetime DEFAULT NULL,'
            . ' `finish_time` datetime DEFAULT NULL,'
            . ' `duration_milliseconds` bigint(20) unsigned NOT NULL DEFAULT 0,'
            . ' `error` text DEFAULT NULL,'
            . ' `progress` mediumtext DEFAULT NULL,'
            . ' PRIMARY KEY (`extension_id`, `migration_name`,'
            . ' `target_kind`, `target_id`),'
            . ' KEY `run_id` (`run_id`),'
            . ' KEY `target` (`target_kind`, `target_id`),'
            . ' KEY `frozen` (`extension_id`, `migration_name`, `state`,'
            . ' `checksum`, `target_kind`, `target_id`),'
            . " CONSTRAINT %i CHECK ((`target_kind` = 'installation')"
            . ' = (`target_id` = 0)),'
            . " CONSTRAINT %i CHECK ((`state` = 'running')"
            . ' = (`finish_time` IS NULL)),'
            . " CONSTRAINT %i CHECK ((`state` = 'failed')"
            . ' = (`error` IS NOT NULL)'
            . ' AND (`error` IS NULL OR JSON_VALID(`error`))),'
            . ' CONSTRAINT %i CHECK (`run_id` IS NOT NULL'
            . " OR `state` IN ('baseline', 'deleted')),"
            . ' FOREIGN KEY (`run_id`) REFERENCES %i (`id`) ON DELETE RESTRICT'
            . ')',
            [
                $connection->checkName('mihratsiia_entry_target'),
                $connection->checkName('mihratsiia_entry_finish'),
                $connection->checkName('mihratsiia_entry_error'),
                $connection->checkName('mihratsiia_entry_run'),
                $connection->tableName(WpdbRuns::NAME),
            ],
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function isEmpty(): bool
    {
        return ! $this->schema->bringUpForReading()
            || null === $this->connection->value(
                $this->connection->prepare(
                    new Fragment('SELECT 1 FROM %i LIMIT 1', [$this->name()]),
                ),
            );
    }

    #[Override]
    public function at(Target $target, array $extensionIds): array
    {
        if ([] === $extensionIds) {
            return [];
        }

        $stored = $this->entries(new Fragment(
            'SELECT * FROM %i WHERE `target_kind` = %s AND `target_id` = %d'
                . ' AND `extension_id` IN ('
                . Connection::placeholders($extensionIds)
                . ') ORDER BY `extension_id`, `migration_name`',
            [
                $this->name(),
                $target->kind()->value,
                $target->id(),
                ...self::values($extensionIds),
            ],
        ));
        $entries = [];

        foreach ($stored as $entry) {
            $id        = $entry->id->migrationId;
            $extension = $id->extensionId->value;

            $entries[$extension][$id->migrationName->value] = $entry;
        }

        return $entries;
    }

    #[Override]
    public function appliedBy(RunId $runId): array
    {
        return $this->entries(new Fragment(
            'SELECT * FROM %i WHERE `run_id` = %d AND `state` IN (%s, %s)'
                . ' ORDER BY `target_kind`, `target_id`, `extension_id`,'
                . ' `migration_name`',
            [
                $this->name(),
                $runId->value,
                State::Applied->value,
                State::RollingBack->value,
            ],
        ));
    }

    #[Override]
    public function frozenEntries(array $extensionIds): array
    {
        if ([] === $extensionIds) {
            return [];
        }

        $states = self::freezingStates();
        $first  = [];

        // grouped by the columns of the key in its order, so the server
        // reads one entry of the key for a group; two states or two kinds
        // of target that froze one checksum give two rows,
        // of which the first target stays
        foreach ($this->entries(new Fragment(
            'SELECT `row`.* FROM %i AS `row` JOIN ('
            . 'SELECT `extension_id`, `migration_name`, `target_kind`,'
            . ' MIN(`target_id`) AS `target_id` FROM %i'
            . ' WHERE `extension_id` IN ('
            . Connection::placeholders($extensionIds)
            . ') AND `state` IN (' . Connection::placeholders($states)
            . ')'
            . ' GROUP BY `extension_id`, `migration_name`, `state`,'
            . ' `checksum`, `target_kind`'
            . ') AS `first` ON `row`.`extension_id` = `first`.`extension_id`'
            . ' AND `row`.`migration_name` = `first`.`migration_name`'
            . ' AND `row`.`target_kind` = `first`.`target_kind`'
            . ' AND `row`.`target_id` = `first`.`target_id`'
            . ' ORDER BY `row`.`extension_id`, `row`.`migration_name`,'
            . ' `row`.`target_kind`, `row`.`target_id`',
            [
                $this->name(),
                $this->name(),
                ...self::values($extensionIds),
                ...$states,
            ],
        )) as $entry) {
            $key = $entry->id->migrationId->label() . ' '
                . $entry->checksum?->value;

            $first[$key] ??= $entry;
        }

        return array_values($first);
    }

    #[Override]
    public function frozenAlike(Entry $entry): ?Entry
    {
        $states = self::freezingStates();
        $alike  = $this->entries(Fragment::joined(
            ' ',
            new Fragment(
                'SELECT * FROM %i WHERE `extension_id` = %s'
                    . ' AND `migration_name` = %s AND `state` IN ('
                    . Connection::placeholders($states) . ')'
                    . ' AND `checksum` <=> %s AND',
                [
                    $this->name(),
                    $entry->id->migrationId->extensionId->value,
                    $entry->id->migrationId->migrationName->value,
                    ...$states,
                    $entry->checksum?->value,
                ],
            ),
            $this->targetScope->anyOf([Scope::Installation, Scope::Network]),
            'ORDER BY `target_kind`, `target_id` LIMIT 1',
        ));

        return $alike[0] ?? null;
    }

    #[Override]
    public function hasAnyOf(ExtensionId $extensionId, Scope $scope): bool
    {
        return $this->schema->bringUpForReading()
            && null !== $this->connection->value(
                $this->connection->prepare(Fragment::joined(
                    ' ',
                    new Fragment(
                        'SELECT 1 FROM %i WHERE `extension_id` = %s AND',
                        [$this->name(), $extensionId->value],
                    ),
                    $this->targetScope->of($scope),
                    'LIMIT 1',
                )),
            );
    }

    #[Override]
    public function migrationIdsOf(
        ExtensionId $extensionId,
        array $scopes,
    ): array {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            static fn(Row $row): MigrationId
                => new MigrationId($extensionId, self::migrationName($row)),
            $this->connection->rows(
                $this->connection->prepare(Fragment::joined(
                    ' ',
                    new Fragment(
                        'SELECT DISTINCT `migration_name` FROM %i'
                            . ' WHERE `extension_id` = %s AND',
                        [$this->name(), $extensionId->value],
                    ),
                    $this->targetScope->anyOf($scopes),
                    'ORDER BY `migration_name`',
                )),
            ),
        );
    }

    #[Override]
    public function migrationIdsAt(Target $target): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::migrationId(...),
            $this->connection->rows(
                $this->connection->prepare(new Fragment(
                    'SELECT `extension_id`, `migration_name` FROM %i'
                        . ' WHERE `target_kind` = %s AND `target_id` = %d'
                        . ' ORDER BY `extension_id`, `migration_name`',
                    [$this->name(), $target->kind()->value, $target->id()],
                )),
            ),
        );
    }

    #[Override]
    public function targets(): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::target(...),
            $this->connection->rows(
                $this->connection->prepare(Fragment::joined(
                    ' ',
                    new Fragment(
                        'SELECT DISTINCT `target_kind`, `target_id` FROM %i'
                            . ' WHERE',
                        [$this->name()],
                    ),
                    $this->targetScope->of(Scope::Network),
                    'ORDER BY `target_kind`, `target_id`',
                )),
            ),
        );
    }

    #[Override]
    public function highestRunId(): ?RunId
    {
        if (! $this->schema->bringUpForReading()) {
            return null;
        }

        return self::runId(
            $this->connection->value(
                $this->connection->prepare(
                    new Fragment(
                        'SELECT MAX(`run_id`) FROM %i',
                        [$this->name()],
                    ),
                ),
            ),
        );
    }

    /**
     * a row with a cursor takes two statements (`write()`), kept together
     * in the transaction that is open, or else in one of their own
     */
    #[Override]
    public function save(Entry $entry): void
    {
        $this->schema->ensure();

        if (null === $entry->progress || $this->connection->isInTransaction()) {
            $this->write($entry);

            return;
        }

        $this->unitOfWork->run(fn() => $this->write($entry));
    }

    /**
     * the schema is brought up before the unit of work opens,
     * since creating a table commits the transaction around it;
     * called inside another unit of work, it is refused
     */
    #[Override]
    public function saveAll(array $entries): void
    {
        if ([] === $entries) {
            return;
        }

        $this->schema->ensure();
        $this->unitOfWork->run(fn() => $this->writeAll($entries));
    }

    #[Override]
    public function realign(MigrationId $migrationId, Checksum $checksum): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $states = self::freezingStates();

        $this->writeWithinReach(new Fragment(
            'UPDATE %i SET `checksum` = %s WHERE `extension_id` = %s'
                . ' AND `migration_name` = %s AND `state` IN ('
                . Connection::placeholders($states) . ') AND',
            [
                $this->name(),
                $checksum->value,
                $migrationId->extensionId->value,
                $migrationId->migrationName->value,
                ...$states,
            ],
        ));
    }

    /**
     * @param list<Entry> $entries
     *
     * @throws DatabaseException
     */
    private function writeAll(array $entries): void
    {
        foreach ($entries as $entry) {
            $this->write($entry);
        }
    }

    /**
     * writes the row of the entry into the table, which is up,
     * its cursor in a statement of its own that holds the cursor once
     * and ASCII alone: `wpdb` searches a statement that is not ASCII
     * for its table to check its text, which fails on one that holds
     * the longest cursor twice (`wpdb::get_table_from_query()`).
     * a transaction keeps the two together, and a statement of the cursor
     * past what the server takes is refused before it is sent.
     *
     * the longest value a save makes is the base64 of the cursor escaped,
     * for which PHP takes two bytes for each of its bytes and 32 beside them.
     * PHP keeps a value of up to 2 MiB less 4 KiB in the chunks it manages,
     * and `Batched::MAXIMUM_CURSOR_BYTES` is the longest cursor within that:
     * for a longer value it asks the system,
     * in sizes that differ between windows and other systems
     *
     * @throws DatabaseException
     */
    private function write(Entry $entry): void
    {
        $key    = self::key($entry->id);
        $values = [
            $entry->state->value,
            $entry->checksum?->value,
            $entry->runId?->value,
            $entry->startTime,
            $entry->finishTime,
            $entry->durationMilliseconds,
            JsonColumn::encodedReason(
                $entry->error,
                Column::TEXT_CAPACITY_BYTES,
            ),
        ];

        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (' . self::COLUMNS
                . ') VALUES (%s, %s, %s, %d, %s, %s, %s, %s, %s, %d, %s, NULL)'
            . ' ON DUPLICATE KEY UPDATE `state` = %s, `checksum` = %s,'
            . ' `run_id` = %s, `start_time` = %s, `finish_time` = %s,'
            . ' `duration_milliseconds` = %d, `error` = %s, `progress` = NULL',
            [$this->name(), ...$key, ...$values, ...$values],
        )));

        if (null !== $entry->progress) {
            $this->connection->writeLong(
                $this->connection->prepare(new Fragment(
                    'UPDATE %i SET `progress` = %s WHERE `extension_id` = %s'
                        . ' AND `migration_name` = %s AND `target_kind` = %s'
                        . ' AND `target_id` = %d',
                    [$this->name(), base64_encode($entry->progress), ...$key],
                )),
            );
        }
    }

    #[Override]
    public function markDeleted(MigrationId $migrationId): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $states = self::freezingStates();

        $this->writeWithinReach(new Fragment(
            'UPDATE %i SET `state` = %s WHERE `extension_id` = %s'
                . ' AND `migration_name` = %s AND `state` IN ('
                . Connection::placeholders($states) . ') AND',
            [
                $this->name(),
                State::Deleted->value,
                $migrationId->extensionId->value,
                $migrationId->migrationName->value,
                ...$states,
            ],
        ));
    }

    /**
     * the statement over the rows of the installation, of the network
     * and of its sites alone
     *
     * @param Fragment $statement one that ends where a condition follows
     *
     * @throws DatabaseException
     */
    private function writeWithinReach(Fragment $statement): void
    {
        $this->connection->write($this->connection->prepare(Fragment::joined(
            ' ',
            $statement,
            $this->targetScope->anyOf([Scope::Installation, Scope::Network]),
        )));
    }

    #[Override]
    public function remove(EntryId $id): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write($this->connection->prepare(new Fragment(
            'DELETE FROM %i WHERE `extension_id` = %s'
                . ' AND `migration_name` = %s AND `target_kind` = %s'
                . ' AND `target_id` = %d',
            [$this->name(), ...self::key($id)],
        )));
    }

    #[Override]
    public function removeMigration(
        MigrationId $migrationId,
        array $scopes,
    ): void {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write(
            $this->connection->prepare(Fragment::joined(
                ' ',
                new Fragment(
                    'DELETE FROM %i WHERE `extension_id` = %s'
                        . ' AND `migration_name` = %s AND',
                    [
                        $this->name(),
                        $migrationId->extensionId->value,
                        $migrationId->migrationName->value,
                    ],
                ),
                $this->targetScope->anyOf($scopes),
            )),
        );
    }

    #[Override]
    public function removeTarget(Target $target): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write(
            $this->connection->prepare(
                new Fragment(
                    'DELETE FROM %i WHERE `target_kind` = %s'
                        . ' AND `target_id` = %d',
                    [$this->name(), $target->kind()->value, $target->id()],
                ),
            ),
        );
    }

    /**
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    private function entries(Fragment $query): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::entry(...),
            $this->connection->rows($this->connection->prepare($query)),
        );
    }

    /**
     * @throws DatabaseException when a time column holds no moment,
     *                           `progress` no base64, or a column a value
     *                           the core does not keep there
     */
    private static function entry(Row $row): Entry
    {
        return Row::read(
            self::NAME,
            static fn(): Entry => self::readEntry($row),
        );
    }

    /**
     * @throws DatabaseException when a time column holds no moment,
     *                           or `progress` no base64
     */
    private static function readEntry(Row $row): Entry
    {
        $runId = $row->nullableInteger('run_id');

        return new Entry(
            new EntryId(
                self::readMigrationId($row),
                self::readTarget($row),
            ),
            State::from($row->text('state')),
            self::checksum($row),
            null === $runId ? null : new RunId($runId),
            $row->nullableMoment('start_time'),
            $row->nullableMoment('finish_time'),
            $row->integer('duration_milliseconds'),
            $row->nullableReason('error'),
            self::progress($row),
        );
    }

    /**
     * @throws DatabaseException when `progress` holds no base64
     */
    private static function progress(Row $row): ?string
    {
        $stored = $row->nullableText('progress');

        if (null === $stored) {
            return null;
        }

        $progress = base64_decode($stored, true);

        if (false === $progress) {
            throw new DatabaseException(
                'the column progress of the tables of the Mihratsiia core holds no base64, in which the core keeps a cursor',
            );
        }

        return $progress;
    }

    /**
     * @throws DatabaseException when the columns name no migration
     */
    private static function migrationId(Row $row): MigrationId
    {
        return Row::read(
            self::NAME,
            static fn(): MigrationId => self::readMigrationId($row),
        );
    }

    private static function readMigrationId(Row $row): MigrationId
    {
        return new MigrationId(
            new ExtensionId($row->text('extension_id')),
            new MigrationName($row->text('migration_name')),
        );
    }

    /**
     * @throws DatabaseException when the column holds no name of a migration
     */
    private static function migrationName(Row $row): MigrationName
    {
        return Row::read(
            self::NAME,
            static fn(): MigrationName
                => new MigrationName($row->text('migration_name')),
        );
    }

    /**
     * @throws DatabaseException when the columns name no target
     */
    private static function target(Row $row): Target
    {
        return Row::read(
            self::NAME,
            static fn(): Target => self::readTarget($row),
        );
    }

    private static function readTarget(Row $row): Target
    {
        return Target::of(
            TargetKind::from($row->text('target_kind')),
            $row->integer('target_id'),
        );
    }

    /**
     * @throws DatabaseException when the value is no run id
     */
    private static function runId(?string $value): ?RunId
    {
        if (null === $value) {
            return null;
        }

        return Row::read(
            self::NAME,
            static fn(): RunId => new RunId((int) $value),
        );
    }

    private static function checksum(Row $row): ?Checksum
    {
        $checksum = $row->nullableText('checksum');

        return null === $checksum ? null : new Checksum($checksum);
    }

    /**
     * the values of the key of a row, in the order `extension_id`,
     * `migration_name`, `target_kind`, `target_id`
     *
     * @return array{string, string, string, int}
     */
    private static function key(EntryId $id): array
    {
        return [
            $id->migrationId->extensionId->value,
            $id->migrationId->migrationName->value,
            $id->target->kind()->value,
            $id->target->id(),
        ];
    }

    /**
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<string>
     */
    private static function values(array $extensionIds): array
    {
        return array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );
    }

    /**
     * @return list<string>
     */
    private static function freezingStates(): array
    {
        return array_map(
            static fn(State $state): string => $state->value,
            State::freezing(),
        );
    }
}
