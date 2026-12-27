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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Failures;

use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Throwable;

/**
 * why something was refused, not reached or stopped, in no language:
 * a code the class that tells it owns, qualified by the namespace
 * of its owner (`QualifiedName`), and the values its words take.
 * the words are chosen where it is shown, in the language of whoever reads it,
 * so a reason kept in a table reads in the language of each later reader.
 * the codes are an open set: a minor version may add one,
 * so code outside that reads a code keeps a branch for a code it does not know
 *
 * @api
 */
final readonly class Reason
{
    /**
     * code that failed as a program fails, an error of PHP or of the database:
     * `detail`, as it was thrown
     */
    public const string FAILED = QualifiedName::PLATFORM_NAMESPACE . '/failed';

    /**
     * @param string $code what happened, a constant of the class that tells it,
     *                     a qualified name
     * @param array<string, string|int> $parameters the values its words take,
     *                                              by name; text a program
     *                                              wrote, such as the message
     *                                              of an error of PHP
     *                                              or of the database,
     *                                              stays as written
     *
     * @throws LogicException when the code is no qualified name
     *
     * @internal
     */
    public function __construct(
        public string $code,
        public array $parameters = [],
    ) {
        QualifiedName::check($code);
    }

    /**
     * code that failed as a program fails, told by what it threw
     *
     * @internal
     */
    public static function failure(string $detail): self
    {
        return new self(self::FAILED, ['detail' => $detail]);
    }

    /**
     * why a failure came: the reason of one the core explains,
     * what any other threw as a failure of code
     *
     * @internal
     */
    public static function of(Throwable $exception): self
    {
        return $exception instanceof Explained
            ? $exception->reason
            : self::failure($exception->getMessage());
    }

    /**
     * the code and the parameters in one line,
     * for a log and for the message of an exception;
     * the operator reads a reason worded in their language instead
     *
     * @internal
     */
    public function summary(): string
    {
        $parameters = [];

        foreach ($this->parameters as $name => $value) {
            $parameters[] = sprintf('%s: %s', $name, $value);
        }

        return [] === $parameters
            ? $this->code
            : sprintf('%s (%s)', $this->code, implode(', ', $parameters));
    }

    /**
     * a parameter as text; empty where the reason has none of the name
     *
     * @internal
     */
    public function text(string $name): string
    {
        return (string) ($this->parameters[$name] ?? '');
    }

    /**
     * a parameter as a number; 0 where the reason has none of the name
     *
     * @internal
     */
    public function number(string $name): int
    {
        return (int) ($this->parameters[$name] ?? 0);
    }
}
