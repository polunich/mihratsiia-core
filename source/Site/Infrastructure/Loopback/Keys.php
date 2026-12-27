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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Loopback;

use JsonException;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Seconds;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Site\Domain\Processes;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Codec;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Random\RandomException;
use UnexpectedValueException;

/**
 * one-time keys, each authorizing one call until it expires
 * and forgotten then (`forgetExpired()`). a key is a row of a table
 * of the installation, which the process of every site reads.
 * the row keeps the SHA-256 of the key, not the key: one who reads
 * the table cannot present a key to the route that serves the call,
 * and a lookup by the hash, whose time tells at most how much
 * of a hash matched, tells nothing of a key.
 * taking a key deletes it,
 * and only the request whose delete removed the row gets the call,
 * so a key serves once even under two requests at a time.
 * issuing creates the schema of the sites where it is missing;
 * a read or a removal finds nothing
 *
 * @internal
 */
final readonly class Keys
{
    public const string NAME = 'mihratsiia_loopback_keys';

    /**
     * how long a key authorizes its call: half the time its caller waits,
     * as a site starts no work of a call past it
     */
    public const int LIFETIME_SECONDS = Processes::LONGEST_WAIT_SECONDS / 2;

    /**
     * the bytes of randomness a key is the hexadecimal of, two characters each
     */
    private const int KEY_BYTES = 16;

    private const int KEY_LENGTH = 2 * self::KEY_BYTES;

    private const string KEY_PATTERN = '/^[0-9a-f]{' . self::KEY_LENGTH . '}$/';

    /**
     * the bytes of a SHA-256 digest, which the table keeps in hexadecimal
     */
    private const int HASH_BYTES = 32;

    private const int HASH_LENGTH = 2 * self::HASH_BYTES;

    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private ClockInterface $clock,
        private Codec $codec,
    ) {}

    /**
     * the table as the schema of the sites creates it. the call is `longtext`,
     * since a call carries what its kind needs without bound. `call`
     * is a reserved word of mariadb, so every query quotes it
     */
    public static function table(Connection $connection): Table
    {
        return new Table(
            $connection->tableName(self::NAME),
            'CREATE TABLE IF NOT EXISTS %i ('
            . '`key_hash` char(' . self::HASH_LENGTH . ') '
            . Column::IDENTIFIER_CHARSET
            . ' NOT NULL,'
            . ' `call` longtext NOT NULL,'
            . ' `expiry_time` datetime NOT NULL,'
            . ' PRIMARY KEY (`key_hash`),'
            . ' KEY `expiry_time` (`expiry_time`),'
            . ' CONSTRAINT %i CHECK (JSON_VALID(`call`))'
            . ')',
            [$connection->checkName('mihratsiia_loopback_key_call')],
        );
    }

    /**
     * @param SentCall<object> $sent
     *
     * @return string the key, which the caller forgets once the call returned
     *
     * @throws DatabaseException
     * @throws LogicException when PHP finds no source of randomness,
     *                        or refuses the lifetime as an interval
     */
    public function issue(SentCall $sent): string
    {
        try {
            $key = bin2hex(random_bytes(self::KEY_BYTES));
        } catch (RandomException $exception) {
            throw new LogicException(
                'PHP found no source of randomness',
                0,
                $exception,
            );
        }

        $this->schema->ensure();
        $this->connection->write($this->connection->prepare(new Fragment(
            'INSERT INTO %i (`key_hash`, `call`, `expiry_time`)'
                . ' VALUES (%s, %s, %s)',
            [
                $this->name(),
                self::hash($key),
                Json::encode($this->codec->encodeCall($sent)),
                Seconds::after($this->clock->now(), self::LIFETIME_SECONDS),
            ],
        )));

        return $key;
    }

    /**
     * the call the key authorizes, null for a key that is malformed, unknown,
     * used or expired, or whose row this release cannot read
     *
     * @return SentCall<object>|null
     *
     * @throws DatabaseException
     */
    public function take(string $key): ?SentCall
    {
        if (
            1 !== preg_match(self::KEY_PATTERN, $key)
            || ! $this->schema->bringUpForReading()
        ) {
            return null;
        }

        $hash = self::hash($key);
        $rows = $this->connection->rows($this->connection->prepare(new Fragment(
            'SELECT `call`, `expiry_time` FROM %i WHERE `key_hash` = %s',
            [$this->name(), $hash],
        )));

        if ([] === $rows || ! $this->forgetHash($hash)) {
            return null;
        }

        try {
            if ($rows[0]->moment('expiry_time') < $this->clock->now()) {
                return null;
            }

            return $this->codec->decodeCall(
                Json::decode($rows[0]->text('call')),
            );
        } catch (DatabaseException|JsonException|UnexpectedValueException) {
            return null;
        }
    }

    /**
     * forgets the expired keys: the calls that never arrived,
     * of a process that ended before it forgot its key,
     * as one a fatal error or the server ends skips its `finally`.
     * they are read without a lock and deleted one by one
     * by the hash alone, which locks the rows in the order
     * `take()` and `forget()` do: a delete by the time of expiry
     * locks the index of the times first, and deadlocks with them.
     * a key read as expired stays expired, so its time needs no second look
     *
     * @throws DatabaseException
     */
    public function forgetExpired(): void
    {
        if (! $this->schema->bringUpForReading()) {
            return;
        }

        $keys = $this->connection->rows($this->connection->prepare(new Fragment(
            'SELECT `key_hash` FROM %i WHERE `expiry_time` < %s',
            [$this->name(), $this->clock->now()],
        )));

        foreach ($keys as $row) {
            $this->forgetHash($row->text('key_hash'));
        }
    }

    /**
     * @return bool whether this request removed the key
     *
     * @throws DatabaseException
     */
    public function forget(string $key): bool
    {
        if (
            1 !== preg_match(self::KEY_PATTERN, $key)
            || ! $this->schema->bringUpForReading()
        ) {
            return false;
        }

        return $this->forgetHash(self::hash($key));
    }

    private static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /**
     * @return bool whether this request removed the key of the hash
     *
     * @throws DatabaseException
     */
    private function forgetHash(string $hash): bool
    {
        return 1 === $this->connection->write(
            $this->connection->prepare(new Fragment(
                'DELETE FROM %i WHERE `key_hash` = %s',
                [$this->name(), $hash],
            )),
        );
    }

    private function name(): string
    {
        return $this->connection->tableName(self::NAME);
    }
}
