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

namespace Polunich\Mihratsiia\Core\Shared\Presentation;

/**
 * the name wordpress shows for a user, as every interface tells it
 *
 * @internal
 */
final class UserName
{
    private function __construct() {}

    /**
     * reads the users into the cache of core in one query,
     * so the name of each is given without a query of its own
     *
     * @param list<int> $userIds
     */
    public static function prime(array $userIds): void
    {
        $known = array_values(array_unique(array_filter($userIds)));

        if ([] !== $known) {
            cache_users($known);
        }
    }

    /**
     * @return string|null null for no user, the id 0,
     *                     and for a user deleted since
     */
    public static function of(int $userId): ?string
    {
        $user = 0 === $userId ? false : get_userdata($userId);

        return false === $user ? null : $user->display_name;
    }
}
