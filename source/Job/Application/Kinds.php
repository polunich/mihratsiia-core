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

namespace Polunich\Mihratsiia\Core\Job\Application;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Kind;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\SiteAnswer;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;

/**
 * the kinds of job of this process, by name, as the modules that add them
 * registered them: one kind a name, each kept as what the platform asks of it
 *
 * @internal
 */
final class Kinds
{
    /**
     * @var array<string, int> how many sites a job of each kind serves
     *                         at a time
     */
    private array $concurrencies = [];

    /**
     * each kind's reading of an answer, as a closure that hands it an answer
     * of its class alone: a kind of one answer is no kind of every answer,
     * so the registry keeps none typed as one
     *
     * @var array<string, Closure(object): SiteAnswer>
     */
    private array $readings = [];

    /**
     * @template A of object
     *
     * @param Kind<A> $kind
     *
     * @throws LogicException when the name of the kind is not qualified
     *                        by the namespace of its module,
     *                        or a kind of the name is registered already
     */
    public function register(Kind $kind): void
    {
        $name  = $kind->name();
        $class = $kind->answerClass();

        QualifiedName::check($name);

        if (isset($this->readings[$name])) {
            throw new LogicException(
                sprintf('a kind of job %s is registered already', $name),
            );
        }

        $this->concurrencies[$name] = $kind->concurrency();
        $this->readings[$name]      = static fn(object $answer): SiteAnswer
            => self::reading($kind, $class, $name, $answer);
    }

    /**
     * @throws LogicException when no kind of the name is registered
     */
    public function concurrency(string $name): int
    {
        if (! isset($this->concurrencies[$name])) {
            throw self::unknown($name);
        }

        return $this->concurrencies[$name];
    }

    /**
     * what the answer of a site's process means to a job of the kind
     *
     * @throws LogicException when no kind of the name is registered,
     *                        or the answer is of another class
     *                        than the kind reads
     */
    public function answered(string $name, object $answer): SiteAnswer
    {
        if (! isset($this->readings[$name])) {
            throw self::unknown($name);
        }

        return $this->readings[$name]($answer);
    }

    /**
     * @return list<string> the names of the kinds,
     *                      in the order they were registered
     */
    public function names(): array
    {
        return array_keys($this->readings);
    }

    /**
     * @template A of object
     *
     * @param Kind<A> $kind
     * @param class-string<A> $class
     *
     * @throws LogicException when the answer is of another class
     *                        than the kind reads
     */
    private static function reading(
        Kind $kind,
        string $class,
        string $name,
        object $answer,
    ): SiteAnswer {
        if (! $answer instanceof $class) {
            throw new LogicException(
                sprintf(
                    'a job of the kind %s was answered with a %s, not a %s',
                    $name,
                    $answer::class,
                    $class,
                ),
            );
        }

        return $kind->answered($answer);
    }

    private static function unknown(string $name): LogicException
    {
        return new LogicException(
            sprintf('no kind of job %s is registered', $name),
        );
    }
}
