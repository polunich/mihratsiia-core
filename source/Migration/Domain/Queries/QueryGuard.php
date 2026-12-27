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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Queries;

/**
 * runs a call into a migration so that a query of it that fails fails the call:
 * a migration reports a failure only by throwing,
 * while the database API a migration writes through may report one
 * by its answer alone, which a migration may leave unread.
 * once a query of the call fails,
 * no later query of the call that may change data reaches the database,
 * so nothing builds on the change that failed
 *
 * @internal
 */
interface QueryGuard
{
    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @param-immediately-invoked-callable $call
     *
     * @return T
     *
     * @throws QueryFailedException when a query of the call failed,
     *                              with what the call threw after it,
     *                              if anything, as its previous
     */
    public function run(callable $call): mixed;
}
