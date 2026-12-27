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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions;

/**
 * @internal the order a migrate run takes extensions in:
 *           each after the extensions it declares in `after`, otherwise
 *           in the order of their kinds (`Presence::loadOrder()`), then by id.
 *           an extension named in `after` that is not among them orders nothing
 */
final readonly class RunOrder
{
    private function __construct() {}

    /**
     * @param array<string, Extension> $extensions by id
     *
     * @return list<Extension>
     *
     * @throws InvalidExtensionException when extensions run
     *                                   after each other in a cycle
     */
    public static function of(array $extensions): array
    {
        $remaining = $extensions;
        $ordered   = [];

        while ([] !== $remaining) {
            $ready = array_filter(
                $remaining,
                static fn(Extension $extension): bool
                    => self::isReady($extension, $remaining),
            );

            if ([] === $ready) {
                $ids = array_keys($remaining);

                sort($ids);

                throw InvalidExtensionException::cycle($ids);
            }

            uasort($ready, self::byLoadOrder(...));

            $next = reset($ready);

            $ordered[] = $next;

            unset($remaining[$next->id->value]);
        }

        return $ordered;
    }

    /**
     * the order of two extensions that may both be placed:
     * by their kinds (`Presence::loadOrder()`), then by id
     */
    private static function byLoadOrder(Extension $left, Extension $right): int
    {
        return [$left->presence->loadOrder(), $left->id->value]
            <=> [$right->presence->loadOrder(), $right->id->value];
    }

    /**
     * whether the extension may be placed:
     * no extension it runs after is left to place
     *
     * @param array<string, Extension> $remaining the extensions left
     *                                            to place, by id
     */
    private static function isReady(
        Extension $extension,
        array $remaining,
    ): bool {
        foreach ($extension->after as $other) {
            if (isset($remaining[$other->value])) {
                return false;
            }
        }

        return true;
    }
}
