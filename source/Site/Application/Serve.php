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

namespace Polunich\Mihratsiia\Core\Site\Application;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\Events\SiteUnreached;
use Polunich\Mihratsiia\Core\Site\Domain\Processes;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * serves a call on a site of the network: in this process where the site
 * is its own, or the site it is creating (`NewSites`), which no process
 * of its own served yet; in a process of the site otherwise (`Processes`),
 * which fails as this process would. a site no process served is told
 * to the modules (`SiteUnreached`), which keep why beside what they last found;
 * a process that was reached and failed is no such site
 *
 * @internal
 */
final readonly class Serve
{
    public function __construct(
        private ServeHere $serveCall,
        private Processes $processes,
        private Sites $sites,
        private Networks $networks,
        private NewSites $newSites,
        private IntegrationEventBus $events,
    ) {}

    /**
     * @template A of object
     *
     * @param SiteId $siteId the site the call is served on,
     *                       the one that chooses the process
     * @param Call<A> $call
     *
     * @return A
     *
     * @throws Explained what the work of the call's kind explains
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    public function __invoke(SiteId $siteId, Call $call): object
    {
        if (
            $this->sites->servedId()->equals($siteId)
            || $this->newSites->isCreating($siteId)
        ) {
            return ($this->serveCall)($call);
        }

        try {
            return $this->processes->serve(
                new SentCall($this->networks->servedId(), $siteId, $call),
            );
        } catch (UnreachedException $exception) {
            $this->events->publish(
                new SiteUnreached($siteId, $exception->reason),
            );

            throw $exception;
        }
    }
}
