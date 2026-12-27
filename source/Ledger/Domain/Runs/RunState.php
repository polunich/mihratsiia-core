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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

use Polunich\Mihratsiia\Core\Shared\Domain\Exhaustive;

/**
 * a row records a run as running or finished; abandoned is never recorded,
 * it is read from the run's own lock (`Run::seenWithLock()`)
 *
 * @api
 */
#[Exhaustive]
enum RunState: string
{
    case Running  = 'running';
    case Finished = 'finished';
    /**
     * left running by a process that died,
     * or that a failure ended before it recorded its end:
     * its own lock (`RunId::lockPurpose()`) is free, since the server frees it
     * when the session ends and `HeldLock::run()` when the work throws
     */
    case Abandoned = 'abandoned';
}
