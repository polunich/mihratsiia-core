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

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\CallHandler;

/**
 * serves a call in this process, on this process's own site and on what lies
 * above it, the network and the installation,
 * by the handler the module of its kind registered (`CallHandler`), one handler
 * a class of call. code that asks for the call may have switched the process
 * to another site: it is served at the site of the process all the same.
 * the limits a call carries are those it is served within,
 * narrowed by whoever passed it on to its own wait
 *
 * @internal
 */
final class ServeHere
{
    /**
     * each handler by the class of its calls, as a closure that hands it a call
     * of that class alone: a handler of one class is no handler of every call,
     * so the registry keeps no handler typed as one
     *
     * @var array<class-string, Closure(Call<object>): object>
     */
    private array $handlers = [];

    public function __construct(
        private readonly Sites $sites,
    ) {}

    /**
     * @template C of Call<A>
     * @template A of object
     *
     * @param CallHandler<C, A> $handler
     *
     * @throws LogicException when a handler of the class is registered already
     */
    public function register(CallHandler $handler): void
    {
        $class = $handler->callClass();

        if (isset($this->handlers[$class])) {
            throw new LogicException(
                sprintf('a handler of %s is registered already', $class),
            );
        }

        $this->handlers[$class] = static fn(Call $call): object
            => self::handle($handler, $class, $call);
    }

    /**
     * @template A of object
     *
     * @param Call<A> $call
     *
     * @return A
     *
     * @throws Explained what the work of the kind explains
     * @throws ListenerFailedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws LogicException when no handler serves the class of the call,
     *                        or the handler answers with another class
     *                        than the call's
     */
    public function __invoke(Call $call): object
    {
        $handle = $this->handlers[$call::class] ?? null;

        if (null === $handle) {
            throw new LogicException(
                sprintf('no handler serves %s', $call::class),
            );
        }

        $answer = $this->sites->switchBack(
            static fn(): object => $handle($call),
        );
        $class = $call->answerClass();

        if (! $answer instanceof $class) {
            throw new LogicException(
                sprintf(
                    'the handler of %s answered with a %s, not a %s',
                    $call::class,
                    $answer::class,
                    $class,
                ),
            );
        }

        return $answer;
    }

    /**
     * the classes of the calls a handler is registered for
     *
     * @return list<class-string>
     */
    public function callClasses(): array
    {
        return array_keys($this->handlers);
    }

    /**
     * @template C of Call<A>
     * @template A of object
     *
     * @param CallHandler<C, A> $handler
     * @param class-string<C> $class
     * @param Call<object> $call
     *
     * @return A
     *
     * @throws Explained
     * @throws ListenerFailedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     * @throws LogicException when the call is of another class
     *                        than the handler serves
     */
    private static function handle(
        CallHandler $handler,
        string $class,
        Call $call,
    ): object {
        if (! $call instanceof $class) {
            throw new LogicException(
                sprintf(
                    'a %s reached the handler of %s',
                    $call::class,
                    $class,
                ),
            );
        }

        return $handler->handle($call);
    }
}
