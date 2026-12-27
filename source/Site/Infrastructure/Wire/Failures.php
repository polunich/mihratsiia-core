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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Wire;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Throwable;
use UnexpectedValueException;

/**
 * the failures the wire carries by kind, each by its code:
 * those of the shared kernel, the refusal of a process of the site to serve
 * the call (`UnreachedException`), and the explained ones a module registers
 * for its kinds of call, so the caller throws what the process of the site
 * threw, as it would serving the call itself. the classes are final,
 * so a failure is of a kind exactly where its class is registered;
 * any other is the defect of that process, carried as `FAILED`
 *
 * @internal
 */
final class Failures
{
    /**
     * the code of a failure of no kind the wire carries:
     * a defect of the process that served the call, or a call it could not read
     */
    public const string FAILED = QualifiedName::PLATFORM_NAMESPACE
        . '/call_failed';

    /**
     * @var array<string, class-string<Throwable>>
     */
    private array $classes = [
        QualifiedName::PLATFORM_NAMESPACE
            . '/lock_held' => LockHeldException::class,
        QualifiedName::PLATFORM_NAMESPACE
            . '/lock_unavailable' => LockUnavailableException::class,
        QualifiedName::PLATFORM_NAMESPACE
            . '/database_failed' => DatabaseException::class,
        QualifiedName::PLATFORM_NAMESPACE
            . '/listener_failed' => ListenerFailedException::class,
        QualifiedName::PLATFORM_NAMESPACE
            . '/site_unreached' => UnreachedException::class,
    ];

    /**
     * how the failures a module registered are thrown again, by their code
     *
     * @var array<string, Closure(Reason, string): Explained>
     */
    private array $explained = [];

    /**
     * @template E of Explained
     *
     * @param string $code a qualified name (`QualifiedName`),
     *                     in the namespace of the module that registers it
     * @param class-string<E> $class a final class
     * @param Closure(Reason, string): E $rebuild the failure again
     *                                            of its reason and of the words
     *                                            that name the process
     *                                            it came from
     *
     * @throws LogicException when the code is no qualified name,
     *                        or the code or the class is registered already
     */
    public function register(
        string $code,
        string $class,
        Closure $rebuild,
    ): void {
        QualifiedName::check($code);

        if (
            isset($this->classes[$code])
            || in_array($class, $this->classes, true)
        ) {
            throw new LogicException(
                sprintf(
                    'the failure %s or its code "%s" is registered already',
                    $class,
                    $code,
                ),
            );
        }

        $this->classes[$code]   = $class;
        $this->explained[$code] = $rebuild;
    }

    /**
     * the code a failure travels by, `FAILED` for one of no kind
     * the wire carries
     */
    public function code(Throwable $exception): string
    {
        $code = array_search($exception::class, $this->classes, true);

        return false === $code ? self::FAILED : $code;
    }

    /**
     * what the process threw, as this process throws it:
     * a lock held by another process, or its refusal to serve the call,
     * as that conflict or refusal, with its reason alone;
     * a failure of a kind the wire carries as that kind, with its reason
     * where it explains one, and any other as the defect of the process it is,
     * each naming the process in its message
     *
     * @param string $address where the failure came from
     *
     * @throws UnexpectedValueException when the code is none the wire knows,
     *                                  or a reason is missing
     */
    public function rebuild(
        string $code,
        string $message,
        ?Reason $reason,
        string $address,
    ): Explained|LockUnavailableException|DatabaseException
    |ListenerFailedException
    |LogicException {
        $words = sprintf('the process of %s failed: %s', $address, $message);
        $class = $this->classes[$code] ?? null;

        if (
            isset($this->explained[$code])
            || LockHeldException::class === $class
            || UnreachedException::class === $class
        ) {
            return $this->explainedAgain($code, $reason, $words);
        }

        if (self::FAILED === $code) {
            return new LogicException($words);
        }

        if (LockUnavailableException::class === $class) {
            return new LockUnavailableException($words);
        }

        if (DatabaseException::class === $class) {
            return new DatabaseException($words);
        }

        if (ListenerFailedException::class === $class) {
            return new ListenerFailedException($words);
        }

        throw new UnexpectedValueException(
            sprintf('error code "%s" is not known', $code),
        );
    }

    /**
     * a failure that explains its reason, thrown again with it:
     * a lock held by another process, or a refusal to serve the call,
     * as that process threw it, a failure a module registered
     * as the module rebuilds it
     *
     * @throws UnexpectedValueException when the reason is missing
     */
    private function explainedAgain(
        string $code,
        ?Reason $reason,
        string $words,
    ): Explained {
        if (null === $reason) {
            throw new UnexpectedValueException('error.reason is missing');
        }

        $rebuild = $this->explained[$code] ?? null;

        if (null !== $rebuild) {
            return $rebuild($reason, $words);
        }

        return UnreachedException::class === $this->classes[$code]
            ? UnreachedException::refused($reason)
            : new LockHeldException($reason);
    }
}
