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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Events;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;

/**
 * delivers the events one module publishes for another, in this process,
 * to every subscriber of the event's class in the order they subscribed,
 * before `publish` returns. a subscriber fails only as the database
 * or the lock fails it: that failure reaches the publisher as it was thrown,
 * and no subscriber after it is called, as a direct call of the subscriber
 * would; any other throwable of a subscriber is its defect
 */
interface IntegrationEventBus
{
    /**
     * @template E of IntegrationEvent
     *
     * @param class-string<E> $event
     * @param Closure(E): void $subscriber
     */
    public function subscribe(string $event, Closure $subscriber): void;

    /**
     * @throws LockHeldException when a subscriber found the lock held
     *                           past its wait
     * @throws LockUnavailableException when the lock failed a subscriber
     * @throws DatabaseException when the core's tables failed a subscriber
     */
    public function publish(IntegrationEvent $event): void;
}
