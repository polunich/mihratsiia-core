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

namespace Polunich\Mihratsiia\Core\App\Infrastructure;

use LogicException;
use Polunich\Mihratsiia\Core\App\Domain\Copies;
use Polunich\Mihratsiia\Core\App\Domain\Copy;

/**
 * the copies of the core as their bootstraps register them on the filter,
 * read each time they are asked for, so a copy registered after the selection
 * counts. this copy is the one selected: no other runs code of the core
 */
final readonly class FilterCopies
{
    public const string FILTER = 'mihratsiia_core_copies';

    /**
     * @param string $directory the directory of this copy,
     *                          as its bootstrap registers it
     */
    public function __construct(
        private string $directory,
    ) {}

    /**
     * @throws LogicException when this copy did not register,
     *                        which only a boot outside the selection leaves
     */
    public function copies(): Copies
    {
        /**
         * filters the copies of the core on the site:
         * the bootstrap of each adds its own,
         * and the newest copy no tool prefixed selects the one
         * that runs at `after_setup_theme`.
         * code outside the core adds none, and takes one off
         * only before the selection: the core runs from a copy the filter holds
         *
         * @param list<array{
         *     version: string,
         *     namespace: string,
         *     directory: string,
         *     requiredPhpVersion: string,
         *     requiredWordPressVersion: string,
         *     select: callable(array<mixed>): void,
         *     init: callable(): void,
         * }> $copies each copy's version, the namespace of its classes,
         *            its directory, the lowest PHP and wordpress it runs on,
         *            the rules that choose the copy that runs from all,
         *            and its boot; a copy of a later version may add keys
         */
        // the name is `FILTER`, which starts with `mihratsiia_`
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        $all      = self::copiesIn(apply_filters(self::FILTER, []));
        $selected = array_find(
            $all,
            fn(Copy $copy): bool => $this->directory === $copy->directory,
        );

        if (null === $selected) {
            throw new LogicException(
                'the core runs from a copy that did not register',
            );
        }

        return new Copies(
            $all,
            $selected,
            PHP_VERSION,
            get_bloginfo('version'),
        );
    }

    /**
     * the copies the filter holds,
     * read as any value a callback of it may have returned:
     * an entry that is no copy is left out
     *
     * @return list<Copy>
     */
    private static function copiesIn(mixed $entries): array
    {
        $copies = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            $copy = is_array($entry) ? Copy::fromArray($entry) : null;

            if (null !== $copy) {
                $copies[] = $copy;
            }
        }

        return $copies;
    }
}
