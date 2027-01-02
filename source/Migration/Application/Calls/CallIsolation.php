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

namespace Polunich\Mihratsiia\Core\Migration\Application\Calls;

/**
 * keeps a call of code apart from the request that makes it,
 * so that what the code stores depends on neither its user nor its language:
 * HTML is stored as the code gives it, whatever the user may store,
 * and a text is translated to the language of the current site
 *
 * @internal
 */
interface CallIsolation
{
    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @param-immediately-invoked-callable $call
     *
     * @return T
     */
    public function run(callable $call): mixed;
}
