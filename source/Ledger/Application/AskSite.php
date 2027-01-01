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

namespace Polunich\Mihratsiia\Core\Ledger\Application;

use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Application\Serve;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * asks a process of a site to read something of the ledger.
 * a read takes no lock in any process, so meeting one is a defect,
 * and the one failure the handlers of the ledger explain
 * is an extension registered wrongly
 *
 * @internal
 */
final readonly class AskSite
{
    public function __construct(
        private Serve $serve,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * asks a site that a caller names. one the network does not have
     * is refused before a process of it is asked,
     * as why a site was unreached is kept beside that site
     *
     * @template A of object
     *
     * @param Call<A> $call one that reads alone
     *
     * @return A
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    public function named(SiteId $siteId, Call $call): object
    {
        if ([] === $this->siteDirectory->load([$siteId])) {
            throw UnreachedException::siteNotFound($siteId);
        }

        return $this($siteId, $call);
    }

    /**
     * @template A of object
     *
     * @param Call<A> $call one that reads alone
     *
     * @return A
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     * @throws LogicException when the call met a lock
     *                        or another explained failure
     */
    public function __invoke(SiteId $siteId, Call $call): object
    {
        try {
            return ($this->serve)($siteId, $call);
        } catch (UnreachedException|InvalidExtensionException $exception) {
            throw $exception;
        } catch (LockHeldException|LockUnavailableException $exception) {
            throw new LogicException(
                sprintf(
                    'the read "%s" of site %d met a lock: %s',
                    $call->kind(),
                    $siteId->value,
                    $exception->getMessage(),
                ),
                previous: $exception,
            );
        } catch (Explained $exception) {
            throw new LogicException(
                sprintf(
                    'the read "%s" of site %d failed with a reason the ledger does not tell: %s',
                    $call->kind(),
                    $siteId->value,
                    $exception->getMessage(),
                ),
                previous: $exception,
            );
        }
    }
}
