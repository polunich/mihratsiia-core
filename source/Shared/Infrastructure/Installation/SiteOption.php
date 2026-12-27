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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * @internal an option of one site; `get_blog_option()` is loaded
 *           on a network alone
 */
final class SiteOption
{
    public static function value(
        SiteId $siteId,
        string $name,
        mixed $default = false,
    ): mixed {
        if (! is_multisite()) {
            return get_option($name, $default);
        }

        return get_blog_option($siteId->value, $name, $default);
    }
}
