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

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\Event;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Throwable;

/**
 * an event is the action `mihratsiia_<name>`, with the event
 * as its one argument. the prefix stays a literal at the start of the name:
 * the prefix check of plugin check finds it there in a name built at run time.
 * a listener's throwable ends the publish as `ListenerFailedException`:
 * `do_action()` leaves the action marked running (`doing_action()`),
 * so nothing may go on past it
 */
final readonly class ActionEventBus implements EventBus
{
    #[Override]
    public function publish(Event ...$events): void
    {
        foreach ($events as $event) {
            try {
                /**
                 * fires for each event published; the name is the prefix
                 * `mihratsiia_` and the name of the event (`Event::name()`)
                 *
                 * @param Event $event what happened
                 */
                do_action('mihratsiia_' . $event::name(), $event);
            } catch (Throwable $exception) {
                throw ListenerFailedException::inAction(
                    'mihratsiia_' . $event::name(),
                    $exception,
                );
            }
        }
    }
}
