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
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\Dependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\RecordedDependency;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;

/**
 * the dependencies as one table of the installation:
 * a row says that the migration of a row of the ledger needs another one,
 * and goes with that row of the ledger.
 * nothing ties it to the row of the needed one,
 * which may lie on a target above its own
 */
final readonly class WpdbDependencies implements Dependencies
{
    public const string NAME = 'mihratsiia_migration_dependencies';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private RelyingRows $relyingRows,
    ) {}

    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `migration_name` varchar(' . MigrationName::MAXIMUM_LENGTH
            . ') ' . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_kind` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES
            . ') ' . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `target_id` bigint(20) unsigned NOT NULL,'
            . ' `needed_extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH
            . ') ' . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `needed_migration_name` varchar('
            . MigrationName::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' PRIMARY KEY (`extension_id`, `migration_name`,'
            . ' `target_kind`, `target_id`,'
            . ' `needed_extension_id`, `needed_migration_name`),'
            . ' KEY `target` (`target_kind`, `target_id`),'
            . ' KEY `needed` (`needed_extension_id`),'
            . ' FOREIGN KEY (`extension_id`, `migration_name`,'
            . ' `target_kind`, `target_id`) REFERENCES %i (`extension_id`,'
            . ' `migration_name`, `target_kind`, `target_id`)'
            . ' ON DELETE CASCADE'
            . ')',
            [$connection->tableName(WpdbEntries::NAME)],
        );
    }

    /**
     * the upgrade that adds the table. the tables its foreign key needs
     * come first, so that one dropped by hand is there again
     *
     * @throws DatabaseException
     */
    public static function create(Connection $connection): void
    {
        foreach ([
            WpdbRuns::table($connection),
            WpdbEntries::table($connection),
            self::table($connection),
        ] as $table) {
            $connection->create($table);
        }
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function at(Target $target, array $extensionIds): array
    {
        if ([] === $extensionIds || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values = array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );

        return array_map(
            self::dependency(...),
            $this->connection->rows(
                $this->connection->prepare(new Fragment(
                    'SELECT * FROM %i WHERE `target_kind` = %s'
                        . ' AND `target_id` = %d AND `extension_id` IN ('
                        . Connection::placeholders($values) . ')',
                    [
                        $this->name(),
                        $target->kind()->value,
                        $target->id(),
                        ...$values,
                    ],
                )),
            ),
        );
    }

    #[Override]
    public function replace(
        Target $target,
        array $extensionIds,
        array $dependencies,
    ): void {
        $kept = self::byKey($this->at($target, $extensionIds));
        $told = self::byKey($dependencies);

        foreach (array_diff_key($kept, $told) as $dependency) {
            $this->drop($dependency);
        }

        foreach (array_diff_key($told, $kept) as $dependency) {
            $this->add($dependency);
        }
    }

    #[Override]
    public function removeOf(EntryId $dependentId): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write($this->connection->prepare(new Fragment(
            'DELETE FROM %i WHERE `extension_id` = %s'
                . ' AND `migration_name` = %s AND `target_kind` = %s'
                . ' AND `target_id` = %d',
            [$this->name(), ...EntryColumns::values($dependentId)],
        )));
    }

    #[Override]
    public function relyingOn(
        ExtensionId $needed,
        Target $target,
        RunId|JobId $except,
    ): array {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return array_map(
            self::dependency(...),
            $this->connection->rows(
                $this->connection->prepare(Fragment::joined(
                    ' ',
                    new Fragment(
                        'SELECT * FROM (SELECT `dependency`.*,'
                            . ' ROW_NUMBER() OVER ('
                            . 'PARTITION BY `dependency`.`extension_id`,'
                            . ' `dependency`.`migration_name`,'
                            . ' `dependency`.`needed_migration_name`'
                            . ' ORDER BY `entry`.`start_time` DESC,'
                            . ' `dependency`.`target_kind`,'
                            . ' `dependency`.`target_id`) AS `place`'
                            . ' FROM %i AS `dependency` JOIN %i AS `entry`'
                            . ' USING (`extension_id`, `migration_name`,'
                            . ' `target_kind`, `target_id`)'
                            . ' WHERE `dependency`.`needed_extension_id` = %s'
                            . ' AND',
                        [$this->name(), $this->entries(), $needed->value],
                    ),
                    $this->relyingRows->from($target, $except),
                    ') AS `relying` WHERE `place` = 1'
                        . ' ORDER BY `extension_id`, `migration_name`,'
                        . ' `needed_migration_name`',
                )),
            ),
        );
    }

    /**
     * @param list<RecordedDependency> $dependencies
     *
     * @return array<string, RecordedDependency>
     */
    private static function byKey(array $dependencies): array
    {
        $byKey = [];

        foreach ($dependencies as $dependency) {
            $byKey[$dependency->key()] = $dependency;
        }

        return $byKey;
    }

    /**
     * @throws DatabaseException when the ledger holds no row
     *                           of the migration that needs the other
     */
    private function add(RecordedDependency $dependency): void
    {
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`extension_id`, `migration_name`,'
                . ' `target_kind`, `target_id`, `needed_extension_id`,'
                . ' `needed_migration_name`) VALUES (%s, %s, %s, %d, %s, %s)',
            [$this->name(), ...self::values($dependency)],
        )));
    }

    /**
     * @throws DatabaseException
     */
    private function drop(RecordedDependency $dependency): void
    {
        $this->connection->write($this->connection->prepare(new Fragment(
            'DELETE FROM %i WHERE `extension_id` = %s'
                . ' AND `migration_name` = %s AND `target_kind` = %s'
                . ' AND `target_id` = %d AND `needed_extension_id` = %s'
                . ' AND `needed_migration_name` = %s',
            [$this->name(), ...self::values($dependency)],
        )));
    }

    private function entries(): string
    {
        return $this->connection->tableName(WpdbEntries::NAME);
    }

    /**
     * the values of the key of a row, in the order of its columns
     *
     * @return array{string, string, string, int, string, string}
     */
    private static function values(RecordedDependency $dependency): array
    {
        return [
            ...EntryColumns::values($dependency->dependent),
            $dependency->needed->extensionId->value,
            $dependency->needed->migrationName->value,
        ];
    }

    /**
     * @throws DatabaseException when the columns name no migration
     *                           or no target
     */
    private static function dependency(Row $row): RecordedDependency
    {
        return Row::read(
            self::NAME,
            static fn(): RecordedDependency => self::readDependency($row),
        );
    }

    private static function readDependency(Row $row): RecordedDependency
    {
        return new RecordedDependency(
            EntryColumns::entryId($row),
            new MigrationId(
                new ExtensionId($row->text('needed_extension_id')),
                new MigrationName($row->text('needed_migration_name')),
            ),
        );
    }
}
