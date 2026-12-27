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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;

/**
 * the database server of the installation, held to the lowest versions
 * the core supports, the ones the site health of wordpress 7.2 recommends:
 * the core creates and changes its tables only on a server at or above them.
 * the server tells its version and, for mariadb, its name
 * (`SELECT VERSION()`), and the version is compared whole,
 * the suffix of its build included, as the site health of wordpress
 * reads and compares them
 */
final class DatabaseServer
{
    public const string REQUIRED_MYSQL_VERSION = '8.4';

    public const string REQUIRED_MARIADB_VERSION = '10.11';

    /**
     * the version the server told, null before it is asked
     */
    private ?string $version = null;

    public function __construct(
        private readonly Connection $connection,
    ) {}

    /**
     * @throws DatabaseException when the server is older than the core
     *                           supports, or its version cannot be read
     */
    public function check(): void
    {
        $this->version ??= (string) $this->connection->value(
            'SELECT VERSION()',
        );

        $required = false === stripos($this->version, 'mariadb')
            ? self::REQUIRED_MYSQL_VERSION
            : self::REQUIRED_MARIADB_VERSION;

        if (version_compare($this->version, $required, '<')) {
            throw new DatabaseException(
                sprintf(
                    'the database server is %s, older than the Mihratsiia core supports: it needs MySQL %s or later, or MariaDB %s or later. upgrade the database server',
                    '' === $this->version
                        ? 'of an unknown version'
                        : $this->version,
                    self::REQUIRED_MYSQL_VERSION,
                    self::REQUIRED_MARIADB_VERSION,
                ),
            );
        }
    }
}
