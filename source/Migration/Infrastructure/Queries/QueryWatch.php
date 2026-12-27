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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Queries;

use Closure;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Throwable;
use wpdb;

/**
 * the queries of one call of `WpdbQueryGuard`, as the filter `query` hands
 * them over: whether one failed, and whether errors were suppressed
 * when the query seen last was sent. each query is judged as the next
 * one comes, and the last as the call ends: `wpdb::query()` forgets
 * the error and the text of a query as it applies the filter to the next
 *
 * @internal
 */
final class QueryWatch
{
    /**
     * a statement that reads, told by its first word after blanks
     * and opening parentheses. `EXPLAIN ANALYZE` and its synonyms
     * run the statement they explain, an `UPDATE` or a `DELETE` among them.
     * a `SELECT` that writes, through a stored function or into a file,
     * is not told apart
     */
    private const string READ_PATTERN = '/^[\s(]*(?:SELECT|SHOW'
        . '|(?:EXPLAIN|DESCRIBE|DESC)(?!\s+ANALYZE\b))\b/i';

    private const string ROLLBACK_PATTERN = '/^\s*ROLLBACK\b/i';

    /**
     * the failure of the call, once a query failed
     *
     * @var (Closure(?Throwable): QueryFailedException)|null
     */
    private ?Closure $failure = null;

    /**
     * whether errors were suppressed when the query seen last was sent,
     * null before the call sends one: an error left by a query
     * before the call is not the call's
     */
    private ?bool $isSuppressed = null;

    public function __construct(
        private readonly wpdb $database,
    ) {}

    /**
     * the callback of the filter `query`: the query to send, emptied
     * once a query of the call failed, but a read and a `ROLLBACK`
     */
    public function filter(mixed $query): string
    {
        $this->judge();

        // `wpdb::query()` sends no query that is falsy
        if (! is_string($query) || '' === $query || '0' === $query) {
            $this->failure ??= static fn(?Throwable $previous)
                => QueryFailedException::emptied($previous);

            return '';
        }

        if (null !== $this->failure && ! self::mayRunAfterAFailure($query)) {
            return '';
        }

        $this->isSuppressed = (bool) $this->database->suppress_errors;

        return $query;
    }

    /**
     * the failure of the call, its last query judged, none where no query
     * failed; a call that failed ends with a `ROLLBACK` (`WpdbQueryGuard`),
     * sent once the filter is removed, so it runs as it is
     *
     * @param Throwable|null $thrown what the call threw, none where it returned
     */
    public function finish(?Throwable $thrown): ?QueryFailedException
    {
        $this->judge();

        if (null === $this->failure) {
            return null;
        }

        $this->database->query('ROLLBACK');

        return ($this->failure)($thrown);
    }

    /**
     * the query seen last failed where it left an error, its errors
     * not suppressed; the first failure of the call is the one kept
     */
    private function judge(): void
    {
        $error = (string) $this->database->last_error;

        if (
            null !== $this->failure
            || false !== $this->isSuppressed
            || '' === $error
        ) {
            return;
        }

        $query         = (string) $this->database->last_query;
        $this->failure = static fn(?Throwable $previous)
            => QueryFailedException::failed($error, $query, $previous);
    }

    private static function mayRunAfterAFailure(string $query): bool
    {
        return 1 === preg_match(self::READ_PATTERN, $query)
            || 1 === preg_match(self::ROLLBACK_PATTERN, $query);
    }
}
