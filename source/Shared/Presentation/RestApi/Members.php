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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi;

use LogicException;
use OutOfBoundsException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Request;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\Values;

/**
 * the members and records a handler reads of a request,
 * which the declaration of its route guarantees:
 * the library's `OutOfBoundsException` for one that is missing
 * is a defect of the declaration or of the handler here,
 * so it is thrown on as a `LogicException`
 *
 * @internal
 */
final class Members
{
    private function __construct() {}

    /**
     * @template T
     *
     * @param Values<T> $values
     *
     * @return T
     *
     * @throws LogicException when the request leaves out a member
     *                        the declaration requires
     */
    public static function required(Values $values, string $name): mixed
    {
        try {
            return $values->get($name);
        } catch (OutOfBoundsException $exception) {
            throw new LogicException(
                sprintf(
                    'the declaration requires "%s", which the request leaves out',
                    $name,
                ),
                0,
                $exception,
            );
        }
    }

    /**
     * @template T
     *
     * @param Values<T> $values
     *
     * @return T|null null where the request leaves the member out
     */
    public static function optional(Values $values, string $name): mixed
    {
        return $values->has($name) ? self::required($values, $name) : null;
    }

    /**
     * @throws LogicException when the route binds no record to the parameter
     */
    public static function record(Request $request, string $parameter): object
    {
        try {
            return $request->record($parameter);
        } catch (OutOfBoundsException $exception) {
            throw new LogicException(
                sprintf('the route binds no record to "%s"', $parameter),
                0,
                $exception,
            );
        }
    }
}
