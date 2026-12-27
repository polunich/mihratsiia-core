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

namespace Polunich\Mihratsiia\Core\Site\Presentation;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\Site;

/**
 * @internal what wordpress shows of a site beside its id and its address, read
 *           for the sites shown alone, as the REST API and WP-CLI show them
 */
final class Profile
{
    private function __construct() {}

    public static function name(SiteId $siteId): string
    {
        if (! is_multisite()) {
            return (string) get_bloginfo('name');
        }

        return (string) get_site($siteId->value)?->blogname;
    }

    /**
     * the address of the site's own admin, ending in a slash,
     * as wordpress gives it
     */
    public static function adminUrl(SiteId $siteId): string
    {
        return get_admin_url($siteId->value);
    }

    /**
     * the sites, their rows of core read into its cache in one query
     * where the installation has a network, so the names of them all
     * cost no query each
     *
     * @param list<Site> $sites
     *
     * @return list<Site>
     */
    public static function primed(array $sites): array
    {
        if (is_multisite() && [] !== $sites) {
            _prime_site_caches(
                array_map(
                    static fn(Site $site): int => $site->id->value,
                    $sites,
                ),
                false,
            );
        }

        return $sites;
    }
}
