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

namespace Polunich\Mihratsiia\Core\Site\Application;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * serves a call another process sent to this one,
 * a process of its site, where both act for one network.
 * a site may move to another network after the sender chose it:
 * the work asked for in one network is then not done in the other,
 * whose operator did not ask for it.
 * the address of a site may lead to the process of another,
 * as its `home` option or a filter of its address does:
 * the work of one site is then not done on the other,
 * and the sender learns which site it reached
 *
 * @internal
 */
final readonly class ServeSentCall
{
    public function __construct(
        private ServeHere $serveHere,
        private Networks $networks,
        private Sites $sites,
    ) {}

    /**
     * @template A of object
     *
     * @param SentCall<A> $sent
     *
     * @return A
     *
     * @throws UnreachedException when the sender acts for another network
     *                            than this process,
     *                            or the call is for another site
     * @throws Explained what the work of the kind explains
     * @throws ListenerFailedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(SentCall $sent): object
    {
        $servedId = $this->sites->servedId();

        if (! $this->networks->servedId()->equals($sent->networkId)) {
            throw UnreachedException::otherNetwork($servedId);
        }

        if (! $servedId->equals($sent->siteId)) {
            throw UnreachedException::otherSite($sent->siteId, $servedId);
        }

        return ($this->serveHere)($sent->call);
    }
}
