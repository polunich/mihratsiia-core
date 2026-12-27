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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Queries;

use RuntimeException;
use Throwable;

/**
 * a query a migration sent failed,
 * and no later query of that call into it that may change data ran:
 * the migration failed, whatever it answered.
 * what the call threw after the failure follows from it,
 * and is the previous of this one
 *
 * @api
 */
final class QueryFailedException extends RuntimeException
{
    /**
     * @internal
     *
     * @param string $error the database's error
     * @param Throwable|null $previous what the call threw after the failure
     */
    public static function failed(
        string $error,
        string $query,
        ?Throwable $previous = null,
    ): self {
        return new self(
            sprintf(
                'a query of the migration failed, and no later query of its call that may change data ran; run a query that may fail under $wpdb->suppress_errors(). the error: %s. the query: %s',
                $error,
                $query,
            ),
            0,
            $previous,
        );
    }

    /**
     * @internal
     *
     * @param Throwable|null $previous what the call threw after the failure
     */
    public static function emptied(?Throwable $previous = null): self
    {
        return new self(
            'a query of the migration was empty, so it did not run, and no later query of its call that may change data ran: $wpdb->prepare() refused the query, or a "query" filter dropped it',
            0,
            $previous,
        );
    }
}
