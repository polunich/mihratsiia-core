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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Failures;

use Throwable;

/**
 * a failure the core tells the operator why of, in no language (`Reason`):
 * its message is the reason in one line, its code and its values,
 * for a log and for the code that catches it.
 * it is a throwable, so a contract that serves the work of any kind declares
 * the failures that work explains as this, without naming their classes.
 * the core alone implements it:
 * code outside catches it and reads its reason, and implements none,
 * so a minor version may add a method to it
 *
 * @api
 */
interface Explained extends Throwable
{
    public Reason $reason { get; }
}
