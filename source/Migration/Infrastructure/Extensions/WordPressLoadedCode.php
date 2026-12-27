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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use WP_CLI;

/**
 * the ways wordpress and WP-CLI load less than the code of the site:
 * the recovery mode pauses the plugins and the theme that failed
 * (`wp_skip_paused_plugins()`, `wp_skip_paused_themes()`); an installation
 * in progress loads no plugin (`wp_get_active_and_valid_plugins()`);
 * and `--skip-plugins` and `--skip-themes` of WP-CLI leave out those they name
 */
final readonly class WordPressLoadedCode implements LoadedCode
{
    #[Override]
    public function isWhole(): bool
    {
        return ActionDiscovery::isReady()
            && ! wp_is_recovery_mode()
            && ! wp_installing()
            && ! self::skipsCode();
    }

    /**
     * the request, or the process of WP-CLI,
     * began before wordpress loaded anything
     */
    #[Override]
    public function ageMicroseconds(): int
    {
        return (int) ceil(timer_float() * 1_000_000);
    }

    /**
     * whether WP-CLI was told to skip plugins or themes:
     * a flag without a value skips all of them (true),
     * one with names skips those (a text)
     */
    private static function skipsCode(): bool
    {
        if (! defined('WP_CLI') || ! WP_CLI || ! class_exists(WP_CLI::class)) {
            return false;
        }

        $config = WP_CLI::get_runner()->config;

        return (bool) $config['skip-plugins'] || (bool) $config['skip-themes'];
    }
}
