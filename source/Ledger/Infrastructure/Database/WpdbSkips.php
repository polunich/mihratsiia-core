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
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\TargetColumns;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;

/**
 * the skips as one table of the installation,
 * keyed as the ledger is: by extension, migration and target.
 * a skip added creates the schema of the ledger where it is missing;
 * any other call finds nothing there
 */
final readonly class WpdbSkips implements Skips
{
    public const string NAME = 'mihratsiia_migration_skips';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private TargetScope $targetScope,
    ) {}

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
            . ' PRIMARY KEY (`extension_id`, `migration_name`,'
            . ' `target_kind`, `target_id`),'
            . ' KEY `target` (`target_kind`, `target_id`),'
            . " CONSTRAINT %i CHECK ((`target_kind` = 'installation')"
            . ' = (`target_id` = 0))'
            . ')',
            [$connection->checkName('mihratsiia_skip_target')],
        );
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
        $skips = [];

        foreach ($this->connection->rows(
            $this->connection->prepare(new Fragment(
                'SELECT `extension_id`, `migration_name` FROM %i'
                    . ' WHERE `target_kind` = %s AND `target_id` = %d'
                    . ' AND `extension_id` IN ('
                    . Connection::placeholders($values)
                    . ')',
                [
                    $this->name(),
                    $target->kind()->value,
                    $target->id(),
                    ...$values,
                ],
            )),
        ) as $row) {
            $extensionId = $row->text('extension_id');

            $skips[$extensionId][$row->text('migration_name')] = true;
        }

        return $skips;
    }

    /**
     * an insert that finds the skip there leaves it as it is;
     * `INSERT IGNORE` would pass over any other refusal of the row as well
     */
    #[Override]
    public function add(EntryId $id): void
    {
        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`extension_id`, `migration_name`,'
                . ' `target_kind`, `target_id`) VALUES (%s, %s, %s, %d)'
                . ' ON DUPLICATE KEY UPDATE `target_id` = `target_id`',
            [$this->name(), ...EntryColumns::values($id)],
        )));
    }

    #[Override]
    public function remove(EntryId $id): void
    {
        $this->writeWhereKept(new Fragment(
            'DELETE FROM %i WHERE `extension_id` = %s'
                . ' AND `migration_name` = %s AND `target_kind` = %s'
                . ' AND `target_id` = %d',
            [$this->name(), ...EntryColumns::values($id)],
        ));
    }

    #[Override]
    public function goneTargets(): array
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
                    $this->targetScope->ofGone(),
                    'ORDER BY `target_kind`, `target_id`',
                )),
            ),
        );
    }

    #[Override]
    public function removeExtension(
        ExtensionId $extensionId,
        array $scopes,
    ): void {
        $this->writeWhereKept(Fragment::joined(
            ' ',
            new Fragment(
                'DELETE FROM %i WHERE `extension_id` = %s AND',
                [$this->name(), $extensionId->value],
            ),
            $this->targetScope->anyOf($scopes),
        ));
    }

    #[Override]
    public function removeTarget(Target $target): void
    {
        $this->writeWhereKept(new Fragment(
            'DELETE FROM %i WHERE `target_kind` = %s AND `target_id` = %d',
            [$this->name(), $target->kind()->value, $target->id()],
        ));
    }

    /**
     * the statement, where the table is there to hold what it drops
     *
     * @throws DatabaseException
     */
    private function writeWhereKept(Fragment $statement): void
    {
        if ($this->schema->bringUpForReading()) {
            $this->connection->write($this->connection->prepare($statement));
        }
    }

    /**
     * @throws DatabaseException when the columns name no target
     */
    private static function target(Row $row): Target
    {
        return Row::read(
            self::NAME,
            static fn(): Target => TargetColumns::target($row),
        );
    }
}
