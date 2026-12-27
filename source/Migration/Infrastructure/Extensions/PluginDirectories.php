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

/**
 * where a file lies in a directory wordpress loads plugins from,
 * the directory of plugins or the directory of must-use plugins
 *
 * @internal
 */
final class PluginDirectories
{
    private function __construct() {}

    /**
     * the path of the file below the directory, null for a file outside it.
     * `__FILE__` names a file by its real path,
     * so a file reached through a link is found where the link is:
     * through the real paths wordpress records of the plugins it loads
     * (`wp_register_plugin_realpath()`), or through a link at the top
     * of the directory, which wordpress records none of for must-use plugins
     */
    public static function location(string $file, string $directory): ?string
    {
        $file      = self::throughRecordedLinks(wp_normalize_path($file));
        $directory = wp_normalize_path($directory);

        if (str_starts_with($file, $directory . '/')) {
            return substr($file, strlen($directory) + 1);
        }

        if (! is_dir($directory)) {
            return null;
        }

        return self::throughTopLevelLinks($file, $directory);
    }

    /**
     * the path of the file below the directory through the entry at its top
     * whose real path holds the file, null where no entry does
     */
    private static function throughTopLevelLinks(
        string $file,
        string $directory,
    ): ?string {
        foreach (scandir($directory) ?: [] as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }

            $target = realpath($directory . '/' . $entry);

            if (false === $target) {
                continue;
            }

            $target = wp_normalize_path($target);

            if ($file === $target) {
                return $entry;
            }

            if (str_starts_with($file, $target . '/')) {
                return $entry . substr($file, strlen($target));
            }
        }

        return null;
    }

    /**
     * the file under the path wordpress loads it from,
     * mapped as `plugin_basename()` maps it
     */
    private static function throughRecordedLinks(string $file): string
    {
        $paths = $GLOBALS['wp_plugin_paths'] ?? [];

        if (! is_array($paths)) {
            return $file;
        }

        arsort($paths);

        foreach ($paths as $path => $realPath) {
            if (
                is_string($path)
                && is_string($realPath)
                && str_starts_with($file, $realPath)
            ) {
                $file = $path . substr($file, strlen($realPath));
            }
        }

        return $file;
    }
}
