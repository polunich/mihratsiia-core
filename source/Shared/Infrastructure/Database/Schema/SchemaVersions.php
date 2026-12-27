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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema;

use Polunich\Mihratsiia\Core\Shared\Domain\CoreVersion;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;

/**
 * the version each module's tables stand at (`Schema`), with the lowest
 * version of the core that may use them (`SchemaVersion`), one row per module
 * of the installation, in a table of its own that every module shares, keyed
 * by the module in its owner's namespace (`QualifiedName`, as `platform/job`),
 * so two owners may each have a module of one name. a module that never brought
 * its tables up has no row
 */
final readonly class SchemaVersions
{
    public const string NAME = 'mihratsiia_schema_versions';

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * the table, which `create()` makes
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`module` varchar(' . QualifiedName::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' `version` int(10) unsigned NOT NULL,'
            . ' `compatible_core_version` varchar('
            . CoreVersion::MAXIMUM_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET . ' NOT NULL,'
            . ' PRIMARY KEY (`module`)'
            . ')',
        );
    }

    /**
     * makes the table where it is missing;
     * a schema does so before it reads its version
     *
     * @throws DatabaseException
     */
    public function create(): void
    {
        $this->connection->create(self::table($this->connection));
    }

    /**
     * what the module's tables stand at, null for a module without a row,
     * as where the table was never made
     *
     * @throws DatabaseException
     */
    public function kept(string $module): ?SchemaVersion
    {
        if (! $this->connection->hasTable($this->name())) {
            return null;
        }

        $rows = $this->connection->rows(
            $this->connection->prepare(new Fragment(
                'SELECT `version`, `compatible_core_version` FROM %i'
                    . ' WHERE `module` = %s',
                [$this->name(), $module],
            )),
        );

        if ([] === $rows) {
            return null;
        }

        return new SchemaVersion(
            $rows[0]->integer('version'),
            $rows[0]->text('compatible_core_version'),
        );
    }

    /**
     * the table must exist (`create()`)
     *
     * @throws DatabaseException
     */
    public function keep(string $module, SchemaVersion $version): void
    {
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`module`, `version`, `compatible_core_version`)'
                . ' VALUES (%s, %d, %s) ON DUPLICATE KEY UPDATE'
                . ' `version` = %d, `compatible_core_version` = %s',
            [
                $this->name(),
                $module,
                $version->version,
                $version->compatibleCoreVersion,
                $version->version,
                $version->compatibleCoreVersion,
            ],
        )));
    }

    /**
     * the highest of the lowest versions of the core the modules' tables
     * keep, as `version_compare()` orders versions: the oldest copy
     * of the core that may use every table of the installation.
     * null where no module brought its tables up
     *
     * @throws DatabaseException
     */
    public function highestCompatibleCoreVersion(): ?string
    {
        if (! $this->connection->hasTable($this->name())) {
            return null;
        }

        $highest = null;

        foreach (
            $this->connection->rows(
                $this->connection->prepare(new Fragment(
                    'SELECT `compatible_core_version` FROM %i',
                    [$this->name()],
                )),
            ) as $row
        ) {
            $version = $row->text('compatible_core_version');

            if (
                null === $highest
                || version_compare($version, $highest, '>')
            ) {
                $highest = $version;
            }
        }

        return $highest;
    }

    /**
     * removes the module's row; where the table was never made there is none
     *
     * @throws DatabaseException
     */
    public function forget(string $module): void
    {
        if (! $this->connection->hasTable($this->name())) {
            return;
        }

        $this->connection->write(
            $this->connection->prepare(
                new Fragment(
                    'DELETE FROM %i WHERE `module` = %s',
                    [$this->name(), $module],
                ),
            ),
        );
    }

    /**
     * removes the table with the version of every module,
     * once each module dropped its tables
     *
     * @throws DatabaseException
     */
    public function drop(): void
    {
        $this->connection->write(
            $this->connection->prepare(
                new Fragment('DROP TABLE IF EXISTS %i', [$this->name()]),
            ),
        );
    }

    private function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }
}
