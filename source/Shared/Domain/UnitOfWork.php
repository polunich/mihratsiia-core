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

namespace Polunich\Mihratsiia\Core\Shared\Domain;

use LogicException;

/**
 * writes of one module that must agree, kept all or none
 */
interface UnitOfWork
{
    /**
     * keeps the writes of the work once it returns;
     * a throwable from the work undoes them and is thrown on.
     * the work may run more than once: a deadlock that ends the transaction
     * undoes its writes, and it runs again from the start.
     * so it has no effect but its writes, as an event or a request
     * would happen again
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws LogicException when the work runs inside another unit of work
     * @throws DatabaseException when the writes cannot be kept
     */
    public function run(callable $work): mixed;
}
