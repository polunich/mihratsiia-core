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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

use LogicException;
use WeakMap;
use wpdb;

/**
 * `$wpdb`'s session, kept while the core relies on what belongs to it:
 * a lock of `GET_LOCK()` and an open transaction.
 * where the server has gone away, `wpdb::query()` connects again
 * and sends the statement on the new session (`wpdb::check_connection()`),
 * which holds neither the lock nor the transaction the old one lost,
 * so a write would land past the lock and outside the transaction.
 * while the session is pinned, `$wpdb` tries no new connection
 * (`reconnect_retries` 0): it ends the request (`dead_db()`), or,
 * once `template_redirect` ran, fails the statement.
 *
 * the pins are counted for each `wpdb`, not for each object of this class,
 * since every object over one `$wpdb` shares its one session.
 * a drop-in `db.php` that connects again on its own, as LudicrousDB does,
 * is out of its reach
 */
final class Session
{
    /**
     * the pins held on each `wpdb`, with the new connections it was let try
     * before the first of them
     *
     * @var WeakMap<wpdb, array{count: int<1, max>, reconnectRetries: int}>|null
     */
    private static ?WeakMap $pins = null;

    public function __construct(
        private readonly wpdb $database,
    ) {}

    /**
     * keeps the session until as many `unpin()` follow
     */
    public function pin(): void
    {
        $pins = self::$pins ??= new WeakMap();
        $held = $pins[$this->database] ?? null;

        if (null !== $held) {
            $pins[$this->database] = [
                'count'            => $held['count'] + 1,
                'reconnectRetries' => $held['reconnectRetries'],
            ];

            return;
        }

        $pins[$this->database] = [
            'count'            => 1,
            'reconnectRetries' => $this->database->reconnect_retries,
        ];
        $this->database->reconnect_retries = 0;
    }

    /**
     * ends one pin; the last gives `$wpdb` back the new connections
     * it was let try before the first
     *
     * @throws LogicException when the session is not pinned,
     *                        a defect of the caller
     */
    public function unpin(): void
    {
        $pins = self::$pins;
        $held = $pins[$this->database] ?? null;

        if (null === $pins || null === $held) {
            throw new LogicException('the session of $wpdb is not pinned');
        }

        if ($held['count'] > 1) {
            $pins[$this->database] = [
                'count'            => $held['count'] - 1,
                'reconnectRetries' => $held['reconnectRetries'],
            ];

            return;
        }

        unset($pins[$this->database]);
        $this->database->reconnect_retries = $held['reconnectRetries'];
    }
}
