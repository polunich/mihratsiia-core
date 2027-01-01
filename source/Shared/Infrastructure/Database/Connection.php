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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use mysqli;
use mysqli_result;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Direction;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Retries\Backoff;
use Random\RandomException;
use wpdb;

/**
 * the core's way to `$wpdb`'s session:
 * each query of the core's tables prepared, run and checked.
 * a query fails on a false result or on `$wpdb->last_error`.
 * the error and the rows of the query before are emptied first
 * (`wpdb::flush()`): `wpdb::query()` answers false and keeps them
 * where the connection is not ready or a `query` filter dropped the statement.
 *
 * a deadlock makes the server roll back the whole transaction
 * of the statement it fails, which under autocommit is that statement alone,
 * so the statement runs again after a pause (`Backoff`).
 * inside a transaction, the earlier writes of it are gone too,
 * and a statement after it would run outside it:
 * the connection refuses every statement until the transaction is rolled back,
 * and the unit of work runs its work again (`WpdbUnitOfWork`).
 * the connection holds whether a transaction is open,
 * so one connection serves a whole process,
 * and pins the session while one is (`Session`)
 */
final class Connection
{
    /**
     * the error number of a deadlock (`ER_LOCK_DEADLOCK`) on mysql
     * and mariadb. the server may write its messages in another language
     * (`lc_messages`), so the number tells a deadlock
     */
    private const int DEADLOCK_ERROR_NUMBER = 1213;

    /**
     * the error number of a table the server does not hold
     * (`ER_NO_SUCH_TABLE`) on mysql and mariadb
     */
    private const int NO_SUCH_TABLE_ERROR_NUMBER = 1146;

    private bool $isInTransaction = false;

    /**
     * the error of the deadlock that ended the open transaction,
     * null while none did
     */
    private ?string $deadlockError = null;

    private readonly Session $session;

    public function __construct(
        private readonly wpdb $database,
        private readonly Backoff $backoff,
    ) {
        $this->session = new Session($database);
    }

    /**
     * the prefix of the installation, not the site's: every table serves
     * the whole installation
     */
    public function tableName(string $name): string
    {
        return $this->database->base_prefix . $name;
    }

    /**
     * the name of a check of a table: a database holds one check of a name,
     * so two installations in one database name theirs apart,
     * as they do their tables
     */
    public function checkName(string $name): string
    {
        return $this->database->base_prefix . $name;
    }

    /**
     * a table of one site, as wordpress names the tables of that site
     */
    public function siteTableName(SiteId $siteId, string $name): string
    {
        return $this->database->get_blog_prefix($siteId->value) . $name;
    }

    /**
     * `wpdb::prepare()` escapes a null as `''`, so a null goes in as a random
     * marker, which its `%s` quotes and which is then replaced by `NULL`
     *
     * @throws DatabaseException
     * @throws LogicException when PHP finds no source of randomness
     */
    public function prepare(Fragment $query): string
    {
        try {
            $marker = bin2hex(random_bytes(16));
        } catch (RandomException $exception) {
            throw new LogicException(
                'PHP found no source of randomness',
                0,
                $exception,
            );
        }

        $prepared = $this->database->prepare(
            $query->sql,
            array_map(
                static fn(
                    int|float|string|DateTimeImmutable|null $argument,
                ): int|float|string => self::bound($argument, $marker),
                $query->arguments,
            ),
        );

        if (! is_string($prepared) || '' === $prepared) {
            throw self::queryFailed($this->database->last_error);
        }

        return str_replace("'" . $marker . "'", 'NULL', $prepared);
    }

    /**
     * the query ends in an order no two rows tie in.
     * one row past the window is read to tell whether the window is the last
     *
     * @param Fragment|null $totalCountQuery a query of one count,
     *                                       null to leave the rows uncounted
     *
     * @return Page<Row>
     *
     * @throws DatabaseException
     */
    public function page(
        Fragment $query,
        Window $window,
        ?Fragment $totalCountQuery = null,
    ): Page {
        $readCount = null === $window->limit || PHP_INT_MAX === $window->limit
            ? null
            : $window->limit + 1;

        if (null === $readCount && 0 === $window->offset) {
            $range = [];
        } else {
            $range = [
                new Fragment(
                    'LIMIT %d OFFSET %d',
                    [$readCount ?? PHP_INT_MAX, $window->offset],
                ),
            ];
        }

        $rows = $this->rows(
            $this->prepare(Fragment::joined(' ', $query, ...$range)),
        );

        return new Page(
            array_slice($rows, 0, $window->limit),
            null === $totalCountQuery
                ? null
                : (int) $this->value($this->prepare($totalCountQuery)),
            isLast: null === $readCount || count($rows) < $readCount,
        );
    }

    /**
     * @return list<Row>
     *
     * @throws DatabaseException
     */
    public function rows(string $query): array
    {
        $rows = $this->read(fn() => $this->database->get_results($query));

        return array_map(
            static fn(object $row): Row => new Row($row),
            is_array($rows)
                ? array_values(array_filter($rows, is_object(...)))
                : [],
        );
    }

    /**
     * the rows of a read the server may refuse, as one over tables
     * it may not hold together. `wpdb` neither prints nor logs the refusal,
     * which the caller answers by reading another way
     *
     * @return list<Row>|null null where the read failed
     */
    public function attempted(string $query): ?array
    {
        $wereSuppressed = (bool) $this->database->suppress_errors();

        try {
            return $this->rows($query);
        } catch (DatabaseException) {
            return null;
        } finally {
            $this->database->suppress_errors($wereSuppressed);
        }
    }

    /**
     * the rows of a read of one table that may not be there,
     * as one the list of tables of one server did not show (`hasOneServer()`).
     * `wpdb` neither prints nor logs the answer that the table is not there
     *
     * @return list<Row>|null null where the server holds no such table
     *
     * @throws DatabaseException where the read fails otherwise
     */
    public function rowsWhereTableExists(string $query): ?array
    {
        $wereSuppressed = (bool) $this->database->suppress_errors();

        try {
            return $this->rows($query);
        } catch (DatabaseException $exception) {
            if (self::NO_SUCH_TABLE_ERROR_NUMBER === $this->errorNumber()) {
                return null;
            }

            throw $exception;
        } finally {
            $this->database->suppress_errors($wereSuppressed);
        }
    }

    /**
     * the first column of the first row, null where there is no row,
     * where the column holds NULL and where it holds an empty text:
     * `wpdb::get_var()` gives null for all three
     *
     * @throws DatabaseException
     */
    public function value(string $query): ?string
    {
        $value = $this->read(fn() => $this->database->get_var($query));

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return int the rows the statement changed,
     *             0 for a statement that changes no row
     *
     * @throws DatabaseException
     */
    public function write(string $query): int
    {
        $result = $this->send(fn() => $this->database->query($query));

        return is_int($result) ? $result : 0;
    }

    /**
     * the bytes of the longest statement the server takes on this session:
     * it refuses a packet as long as its `max_allowed_packet` or longer
     * (`net_realloc()` of mysql and of mariadb),
     * and the packet of a statement holds the byte of its command first
     *
     * @throws DatabaseException
     */
    public function longestStatementBytes(): int
    {
        $answer      = $this->value('SELECT @@SESSION.max_allowed_packet');
        $packetBytes = filter_var($answer, FILTER_VALIDATE_INT);

        if (false === $packetBytes) {
            throw self::queryFailed(
                sprintf(
                    'the server answered %s for its max_allowed_packet, which is no number of bytes',
                    // the value as PHP writes it,
                    // its type seen, for the message
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
                    var_export($answer, true),
                ),
            );
        }

        return $packetBytes - 1 - 1;
    }

    /**
     * writes a statement that can be longer than the server takes:
     * the server closes the session on one (`ER_NET_PACKET_TOO_LARGE`),
     * which ends the request while the session is pinned (`Session`),
     * so it is refused before it is sent
     *
     * @throws DatabaseException
     */
    public function writeLong(string $query): int
    {
        $statementBytes = strlen($query);
        $longestBytes   = $this->longestStatementBytes();

        if ($statementBytes > $longestBytes) {
            throw new DatabaseException(
                sprintf(
                    'a statement of %d bytes is past the %d the database server takes by its max_allowed_packet, on which the server would close the session; raise the max_allowed_packet of the server',
                    $statementBytes,
                    $longestBytes,
                ),
            );
        }

        return $this->write($query);
    }

    /**
     * @throws LogicException when a transaction is open: `START TRANSACTION`
     *                        would commit it, and mysql nests no transaction
     * @throws DatabaseException
     */
    public function begin(): void
    {
        if ($this->isInTransaction) {
            throw new LogicException(
                'a transaction is open on the session, and MySQL nests no transaction',
            );
        }

        $this->send(fn() => $this->database->query('START TRANSACTION'));

        $this->isInTransaction = true;
        $this->session->pin();
    }

    /**
     * @throws DatabaseException where the commit fails or a deadlock ended
     *                           the transaction, which stays open
     *                           until `rollBack()`
     */
    public function commit(): void
    {
        $this->send(fn() => $this->database->query('COMMIT'));

        $this->isInTransaction = false;
        $this->session->unpin();
    }

    /**
     * the connection counts the transaction ended before it sends
     * the statement, whether the statement then succeeds or not,
     * so a deadlock that fails it sends it again
     * as it does a statement outside a transaction.
     * the session stays pinned until the statement returns,
     * as the transaction lasts until it ends
     *
     * @throws DatabaseException
     */
    public function rollBack(): void
    {
        $wasInTransaction      = $this->isInTransaction;
        $this->isInTransaction = false;
        $this->deadlockError   = null;

        try {
            $this->send(fn() => $this->database->query('ROLLBACK'));
        } finally {
            if ($wasInTransaction) {
                $this->session->unpin();
            }
        }
    }

    /**
     * whether a transaction is open on the session, which a statement
     * that defines a table would commit
     */
    public function isInTransaction(): bool
    {
        return $this->isInTransaction;
    }

    /**
     * whether a deadlock ended the open transaction: its writes are gone,
     * and its work may run again once it is rolled back
     */
    public function isTransactionDeadlocked(): bool
    {
        return null !== $this->deadlockError;
    }

    /**
     * the table takes the charset and collation of the installation,
     * and the engine whose transactions the units of work
     * and whose foreign keys the tables rely on:
     * a server whose default engine is another, as MyISAM,
     * would make a table that rolls nothing back and enforces no key
     *
     * @throws DatabaseException
     */
    public function create(Table $table): void
    {
        $this->write(
            $this->prepare(new Fragment(
                $table->definition,
                [$table->name, ...$table->identifiers],
            ))
                . ' ENGINE=InnoDB '
                . $this->database->get_charset_collate(),
        );
    }

    /**
     * looked up by name in `information_schema.TABLES`,
     * not by `SHOW TABLES LIKE`, which matches every table of the database,
     * and a network has tables for each of its sites.
     * a row found is the answer, whatever name it bears:
     * a server that keeps the names of its tables in lower case
     * finds the table by any case and lists it in lower case
     *
     * @throws DatabaseException
     */
    public function hasTable(string $name): bool
    {
        return null !== $this->value($this->prepare(new Fragment(
            'SELECT `TABLE_NAME` FROM `information_schema`.`TABLES`'
                . ' WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = %s',
            [$name],
        )));
    }

    /**
     * whether every statement of this process goes to one server:
     * `wpdb` itself holds one session, while a class that extends it
     * may send the statements of some tables to another server
     */
    public function hasOneServer(): bool
    {
        return wpdb::class === $this->database::class;
    }

    /**
     * @return list<string> the names of the columns of the table, in its order;
     *                      none where the table is not there
     *
     * @throws DatabaseException
     */
    public function columnsOf(string $tableName): array
    {
        return array_map(
            static fn(Row $row): string => $row->text('name'),
            $this->rows($this->prepare(new Fragment(
                'SELECT `COLUMN_NAME` AS `name` FROM `information_schema`.`COLUMNS`'
                    . ' WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = %s'
                    . ' ORDER BY `ORDINAL_POSITION`',
                [$tableName],
            ))),
        );
    }

    public function insertId(): int
    {
        return $this->database->insert_id;
    }

    /**
     * a `LIKE` pattern of the text anywhere, its wildcards escaped
     */
    public function containing(string $text): string
    {
        return '%' . $this->database->esc_like($text) . '%';
    }

    /**
     * a `LIKE` pattern of the prefix, its wildcards escaped
     */
    public function startingWith(string $prefix): string
    {
        return $this->database->esc_like($prefix) . '%';
    }

    /**
     * a `LIKE` pattern of the suffix, its wildcards escaped
     */
    public function endingWith(string $suffix): string
    {
        return '%' . $this->database->esc_like($suffix);
    }

    /**
     * @return 'ASC'|'DESC'
     */
    public static function orderKeyword(Direction $direction): string
    {
        return match ($direction) {
            Direction::Ascending  => 'ASC',
            Direction::Descending => 'DESC',
        };
    }

    /**
     * the placeholders of an `IN` list, refused for no value:
     * `IN ()` is a syntax error
     *
     * @param list<mixed> $values
     *
     * @return literal-string
     */
    public static function placeholders(array $values): string
    {
        if ([] === $values) {
            throw new InvalidArgumentException(
                'an IN list needs at least one value',
            );
        }

        return implode(', ', array_fill(0, count($values), '%s'));
    }

    /**
     * an argument as `wpdb::prepare()` takes it: the marker for a null,
     * and a moment as a column keeps one
     */
    private static function bound(
        int|float|string|DateTimeImmutable|null $argument,
        string $marker,
    ): int|float|string {
        if (null === $argument) {
            return $marker;
        }

        if ($argument instanceof DateTimeImmutable) {
            return Moment::toColumn($argument);
        }

        return $argument;
    }

    /**
     * runs a call of `wpdb` that reads. `wpdb` answers a read it did not send,
     * as it has no connection or a `query` filter dropped the query,
     * like a read that found no row, so a read stands
     * only where the server gave a result
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @param-immediately-invoked-callable $call
     *
     * @return T|false
     *
     * @throws DatabaseException
     */
    private function read(callable $call): mixed
    {
        return $this->send(fn(): mixed => $this->readOnce($call));
    }

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @param-immediately-invoked-callable $call
     *
     * @return T|false what the call read, false where the server
     *                 gave no result
     */
    private function readOnce(callable $call): mixed
    {
        $read = $call();

        return $this->database->result instanceof mysqli_result
            ? $read
            : false;
    }

    /**
     * runs a call of `wpdb` that sends one statement,
     * again after a pause where a deadlock rolled back the statement alone
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @param-immediately-invoked-callable $call
     *
     * @return T
     *
     * @throws DatabaseException
     */
    private function send(callable $call): mixed
    {
        if (null !== $this->deadlockError) {
            throw new DatabaseException(
                sprintf(
                    'a deadlock ended the transaction of the tables of the Mihratsiia core, and no query runs in it until it is rolled back: %s',
                    $this->deadlockError,
                ),
            );
        }

        $retries = $this->backoff->start();

        while (true) {
            $this->database->flush();

            $result = $call();
            $error  = $this->database->last_error;

            if (! $this->isDeadlock()) {
                if (false === $result || '' !== $error) {
                    throw self::queryFailed($error);
                }

                return $result;
            }

            if ($this->isInTransaction) {
                $this->deadlockError = $error;

                throw self::queryFailed($error);
            }

            if (! $retries->pauseBeforeNextRun()) {
                throw self::queryFailed($error);
            }
        }
    }

    /**
     * @param string $error the error of the server or of `wpdb`,
     *                      empty where `wpdb` told none
     */
    private static function queryFailed(string $error): DatabaseException
    {
        if ('' === $error) {
            return new DatabaseException(
                'a query of the tables of the Mihratsiia core failed: the database connection is not ready or a "query" filter dropped the query',
            );
        }

        return new DatabaseException(
            sprintf(
                'a query of the tables of the Mihratsiia core failed: %s',
                $error,
            ),
        );
    }

    /**
     * whether the server failed the last statement with a deadlock.
     * the number on the handle is that of the last statement the server
     * answered, so it counts only where `wpdb` took its error from the handle:
     * an error `wpdb` sets itself, as for a query it refuses to send,
     * leaves the number of an earlier statement: the one before,
     * or one `wpdb` sent to check the query
     */
    private function isDeadlock(): bool
    {
        return self::DEADLOCK_ERROR_NUMBER === $this->errorNumber();
    }

    /**
     * the number of the error the server gave the last statement,
     * null where `wpdb` holds another error than the handle
     */
    private function errorNumber(): ?int
    {
        $handle = $this->database->dbh;

        // `wpdb` keeps no number of its last error, so the handle is read,
        // as `wpdb::query()` does itself
        if (
            ! $handle instanceof mysqli
            // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_error
            || mysqli_error($handle) !== $this->database->last_error
        ) {
            return null;
        }

        // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno
        return mysqli_errno($handle);
    }
}
