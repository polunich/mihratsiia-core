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

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\TargetColumns;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use ValueError;

/**
 * the columns by which a row names a migration on a target: `extension_id`,
 * `migration_name`, `target_kind` and `target_id`. what is read of a row
 * is read within `Row::read()`, which tells the table where it names none
 */
final class EntryColumns
{
    private function __construct() {}

    /**
     * @return array{string, string, string, int} in the order of the columns
     */
    public static function values(EntryId $id): array
    {
        return [
            $id->migrationId->extensionId->value,
            $id->migrationId->migrationName->value,
            ...TargetColumns::values($id->target),
        ];
    }

    /**
     * @throws InvalidArgumentException
     * @throws ValueError
     */
    public static function entryId(Row $row): EntryId
    {
        return new EntryId(
            self::migrationId($row),
            TargetColumns::target($row),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function migrationId(Row $row): MigrationId
    {
        return new MigrationId(
            new ExtensionId($row->text('extension_id')),
            new MigrationName($row->text('migration_name')),
        );
    }
}
