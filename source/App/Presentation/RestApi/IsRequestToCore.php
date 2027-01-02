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

namespace Polunich\Mihratsiia\Core\App\Presentation\RestApi;

/**
 * whether the web request this process serves is one to the REST API
 * of the core, the calls between the sites of a network among them.
 * the route is read from the request itself,
 * since wordpress parses it only after `wp_loaded`
 */
final readonly class IsRequestToCore
{
    public function __invoke(): bool
    {
        // the value picks no data and changes nothing
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
        $route = $_REQUEST['rest_route'] ?? null;

        if (is_string($route)) {
            return self::isOfCore($route);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $uri  = $_SERVER['REQUEST_URI'] ?? null;
        $path = is_string($uri) ? wp_parse_url($uri, PHP_URL_PATH) : null;

        if (! is_string($path)) {
            return false;
        }

        $prefix = '/' . rest_get_url_prefix() . '/';
        $start  = strpos($path, $prefix);

        return false !== $start
            && self::isOfCore(substr($path, $start + strlen($prefix)));
    }

    private static function isOfCore(string $route): bool
    {
        return str_starts_with(
            trim($route, '/') . '/',
            Declaration::ROUTE_NAMESPACE . '/',
        );
    }
}
