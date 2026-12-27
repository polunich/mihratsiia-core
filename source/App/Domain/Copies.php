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

namespace Polunich\Mihratsiia\Core\App\Domain;

/**
 * every copy of the core on the site and the one selected,
 * with the versions of PHP and wordpress the site runs,
 * which tell why a copy was passed over
 */
final readonly class Copies
{
    /**
     * @param list<Copy> $all every copy, in the order they registered
     */
    public function __construct(
        public array $all,
        public Copy $selected,
        private string $phpVersion,
        private string $wordPressVersion,
    ) {}

    /**
     * what the selection made of a copy: the first standing that holds
     */
    public function standingOf(Copy $copy): Standing
    {
        if ($copy->namespace !== $this->selected->namespace) {
            return Standing::Prefixed;
        }

        if ($copy->directory === $this->selected->directory) {
            return Standing::Selected;
        }

        if (
            version_compare($this->phpVersion, $copy->requiredPhpVersion, '<')
        ) {
            return Standing::NeedsNewerPhp;
        }

        if (
            version_compare(
                $this->wordPressVersion,
                $copy->requiredWordPressVersion,
                '<',
            )
        ) {
            return Standing::NeedsNewerWordPress;
        }

        return version_compare($copy->version, $this->selected->version, '>')
            ? Standing::RegisteredLate
            : Standing::Superseded;
    }

    /**
     * the copies the selection left with the standing given
     *
     * @return list<Copy>
     */
    public function withStanding(Standing $standing): array
    {
        return array_values(array_filter(
            $this->all,
            fn(Copy $copy): bool => $standing === $this->standingOf($copy),
        ));
    }

    /**
     * the copies of a version lower than the one given, as `version_compare()`
     * orders versions, in the order they registered
     *
     * @return list<Copy>
     */
    public function olderThan(string $version): array
    {
        return array_values(array_filter(
            $this->all,
            static fn(Copy $copy): bool
                => version_compare($copy->version, $version, '<'),
        ));
    }
}
