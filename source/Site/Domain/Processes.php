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

namespace Polunich\Mihratsiia\Core\Site\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * the processes of the other sites of the network:
 * a process loads the code of one site, so what the code of another site
 * registers is reached in a process of that site
 */
interface Processes
{
    /**
     * the longest a caller waits for a process of another site to answer,
     * where its own wait is bounded, as a request's is:
     * as long as wordpress waits for one site as it upgrades the network
     */
    public const int LONGEST_WAIT_SECONDS = 120;

    /**
     * serves the call in a process of the site it is for,
     * a site other than the one this process serves,
     * which answers it as it would serve it itself:
     * a failure that process meets comes back as the failure it threw,
     * its refusal of a call made for another network or another site among them
     *
     * @template A of object
     *
     * @param SentCall<A> $sent
     *
     * @return A
     *
     * @throws Explained what the work explains in that process
     * @throws LockHeldException when another process holds the lock
     * @throws LockUnavailableException when the lock failed that process
     * @throws DatabaseException when the core's tables failed that process
     * @throws ListenerFailedException when a listener of the core's actions
     *                                 failed that process
     * @throws UnreachedException when no process of the site served the call
     */
    public function serve(SentCall $sent): object;
}
