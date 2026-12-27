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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Events;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEvent;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Throwable;

/**
 * the subscribers of this process, held by the class of the event they take
 */
final class InMemoryIntegrationEventBus implements IntegrationEventBus
{
    /**
     * each subscriber takes the event of its key alone,
     * as `subscribe()` was told
     *
     * @var array<class-string<IntegrationEvent>, list<Closure>>
     */
    private array $subscribers = [];

    #[Override]
    public function subscribe(string $event, Closure $subscriber): void
    {
        $this->subscribers[$event][] = $subscriber;
    }

    /**
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws LogicException when a subscriber throws what a subscriber may not
     */
    #[Override]
    public function publish(IntegrationEvent $event): void
    {
        foreach ($this->subscribers[$event::class] ?? [] as $subscriber) {
            try {
                $subscriber($event);
            } catch (
                LockHeldException
                |LockUnavailableException
                |DatabaseException $exception
            ) {
                throw $exception;
            } catch (Throwable $exception) {
                throw new LogicException(
                    sprintf(
                        'a subscriber of %s failed: %s',
                        $event::class,
                        $exception->getMessage(),
                    ),
                    0,
                    $exception,
                );
            }
        }
    }
}
