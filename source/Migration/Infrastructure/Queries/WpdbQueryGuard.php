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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Queries;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryGuard;
use Throwable;
use wpdb;

/**
 * watches the queries of a call through the filter `query`,
 * which `wpdb::query()` applies to each query
 * before it forgets the error and the text of the query before:
 * a callback of the filter finds there whether that query failed.
 * a query sent while `$wpdb->suppress_errors()` holds may fail,
 * as `dbDelta()` asks for a table that may not exist yet.
 * a query left empty does not run, and counts as failed:
 * `$wpdb->prepare()` answers null or an empty string for one it refuses.
 * the callback runs last, so a query that another callback sends
 * while the filter runs is judged before the query it was sent for.
 *
 * once a query failed, the callback empties each later query
 * but a read and a `ROLLBACK`,
 * and `wpdb::query()` answers false without sending it.
 * a read still runs: wordpress caches what a read finds,
 * the absence of an option or of the metadata of a post included,
 * and an emptied read would leave the cache telling that the rows are gone.
 * a call that failed ends with a `ROLLBACK`,
 * which ends a transaction the call left open:
 * the next `START TRANSACTION` of the session would commit it.
 * a throw from inside the filter would leave wordpress telling
 * that the filter still runs (`doing_filter()`) for the rest of the process.
 *
 * it sees what `wpdb::query()` sends through the `$wpdb` it is given:
 * neither `$wpdb->dbh` used directly nor another `wpdb`.
 * `WpdbQueryGuardTest` guards the order of wordpress it relies on
 */
final readonly class WpdbQueryGuard implements QueryGuard
{
    /**
     * after every callback of the filter registered before the call
     */
    private const int FILTER_PRIORITY = PHP_INT_MAX;

    public function __construct(
        private wpdb $database,
    ) {}

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    #[Override]
    public function run(callable $call): mixed
    {
        $watch  = new QueryWatch($this->database);
        $filter = $watch->filter(...);

        add_filter('query', $filter, self::FILTER_PRIORITY);

        try {
            $result = $call();
        } catch (Throwable $exception) {
            remove_filter('query', $filter, self::FILTER_PRIORITY);

            throw $watch->finish($exception) ?? $exception;
        }

        remove_filter('query', $filter, self::FILTER_PRIORITY);

        $failed = $watch->finish(null);

        if (null !== $failed) {
            throw $failed;
        }

        return $result;
    }
}
