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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Owners;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;

/**
 * the owner of each extension id, one row per id.
 * the location is a path as the file system names it, any bytes, kept
 * in a binary column, which stores and compares every byte. a text column
 * fails it three ways: `wpdb::query()` refuses a query holding bytes
 * the table's charset cannot hold, which would end every run
 * of the extension; the session cuts a text past the column
 * without an error (`wpdb::$incompatible_modes`), a `blob` past 65535 bytes
 * as well; and a collation that pads ignores trailing spaces, so a hand-over
 * would find a location that differs by them.
 * recording creates the schema of the ledger where it is missing;
 * a read or a removal finds nothing
 */
final readonly class WpdbOwners implements Owners
{
    public const string NAME = 'mihratsiia_migration_owners';

    public function __construct(
        private Connection $connection,
        private Schema $schema,
    ) {}

    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`extension_id` varchar(' . ExtensionId::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `kind` varchar(' . Column::ENUM_VALUE_CAPACITY_BYTES . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `location` mediumblob NOT NULL,'
            . ' PRIMARY KEY (`extension_id`)'
            . ')',
        );
    }

    public function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }

    #[Override]
    public function load(array $extensionIds): array
    {
        if ([] === $extensionIds || ! $this->schema->bringUpForReading()) {
            return [];
        }

        $values = array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );

        return self::byExtension(
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT * FROM %i WHERE `extension_id` IN ('
                    . Connection::placeholders($values)
                . ')',
                [$this->name(), ...$values],
            ))),
        );
    }

    #[Override]
    public function all(): array
    {
        if (! $this->schema->bringUpForReading()) {
            return [];
        }

        return self::byExtension(
            $this->connection->rows(
                $this->connection->prepare(
                    new Fragment('SELECT * FROM %i', [$this->name()]),
                ),
            ),
        );
    }

    /**
     * an insert that finds the id taken writes no row and is no error
     */
    #[Override]
    public function add(ExtensionId $extensionId, Owner $owner): bool
    {
        $this->schema->ensure();

        $added = $this->connection->write($this->connection->prepare(
            new Fragment(
                'INSERT IGNORE INTO %i (`extension_id`, `kind`, `location`)'
                    . ' VALUES (%s, %s, %s)',
                [
                    $this->name(),
                    $extensionId->value,
                    $owner->kind->value,
                    $owner->location,
                ],
            ),
        ));

        return 1 === $added;
    }

    #[Override]
    public function handOver(
        ExtensionId $extensionId,
        Owner $from,
        Owner $to,
    ): void {
        if ($from->equals($to)) {
            throw new LogicException('an extension is handed over to itself');
        }

        $this->schema->ensure();

        $changed = $this->connection->write(
            $this->connection->prepare(new Fragment(
                'UPDATE %i SET `kind` = %s, `location` = %s'
                    . ' WHERE `extension_id` = %s AND `kind` = %s'
                    . ' AND `location` = %s',
                [
                    $this->name(),
                    $to->kind->value,
                    $to->location,
                    $extensionId->value,
                    $from->kind->value,
                    $from->location,
                ],
            )),
        );

        if (1 !== $changed) {
            throw new DatabaseException(
                sprintf(
                    'a row of the table %s changed after it was read: another process wrote it without the lock',
                    self::NAME,
                ),
            );
        }
    }

    #[Override]
    public function remove(ExtensionId $extensionId): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $this->connection->write(
            $this->connection->prepare(
                new Fragment(
                    'DELETE FROM %i WHERE `extension_id` = %s',
                    [$this->name(), $extensionId->value],
                ),
            ),
        );
    }

    /**
     * @param list<Row> $rows
     *
     * @return array<string, Owner>
     *
     * @throws DatabaseException
     */
    private static function byExtension(array $rows): array
    {
        $owners = [];

        foreach ($rows as $row) {
            $owners[$row->text('extension_id')] = Row::read(
                self::NAME,
                static fn(): Owner => self::readOwner($row),
            );
        }

        return $owners;
    }

    private static function readOwner(Row $row): Owner
    {
        return new Owner(
            OwnerKind::from($row->text('kind')),
            $row->text('location'),
        );
    }
}
