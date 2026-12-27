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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;

/**
 * the directories wordpress loads plugins, must-use plugins and themes from.
 * a plugin is located by the path of its file below the directory
 * of plugins or, where a site loads it as a must-use plugin, below
 * the directory of must-use plugins; a must-use plugin by the path
 * of its file below the directory of must-use plugins
 * (`PluginDirectories`); a theme by its directory
 */
final readonly class WordPressInstalledCode implements InstalledCode
{
    /**
     * the file wordpress reads a theme from, the one every theme has
     * (`WP_Theme`), below the directory of the theme
     */
    private const string THEME_MAIN_FILE = 'style.css';

    #[Override]
    public function owner(
        ExtensionId $extensionId,
        OwnerKind $kind,
        string $path,
    ): Owner {
        $owner = $this->installedOwner($kind, $path);

        if (null === $owner) {
            throw InvalidExtensionException::notInstalled(
                $extensionId,
                $kind,
                $path,
            );
        }

        return $owner;
    }

    #[Override]
    public function installedOwner(OwnerKind $kind, string $path): ?Owner
    {
        $location = match ($kind) {
            OwnerKind::MustUsePlugin => PluginDirectories::location(
                $path,
                WPMU_PLUGIN_DIR,
            ),
            OwnerKind::Plugin => PluginDirectories::location(
                $path,
                WP_PLUGIN_DIR,
            ) ?? PluginDirectories::location($path, WPMU_PLUGIN_DIR),
            OwnerKind::Theme => $path,
        };

        if (null === $location || '' === $location) {
            return null;
        }

        $owner = new Owner($kind, $location);

        return $this->isInstalled($owner) ? $owner : null;
    }

    /**
     * a plugin's file in the directory of plugins or of must-use plugins,
     * which name a plugin by the same path below them (`plugin_basename()`),
     * a must-use plugin's file in its directory,
     * a theme wordpress finds in a directory of themes
     */
    #[Override]
    public function isInstalled(Owner $owner): bool
    {
        return match ($owner->kind) {
            OwnerKind::MustUsePlugin => is_file(
                WPMU_PLUGIN_DIR . '/' . $owner->location,
            ),
            OwnerKind::Plugin => is_file(WP_PLUGIN_DIR . '/' . $owner->location)
                || is_file(WPMU_PLUGIN_DIR . '/' . $owner->location),
            OwnerKind::Theme => wp_get_theme($owner->location)->exists(),
        };
    }

    /**
     * the time is read anew at each call: PHP keeps what it read
     * of a file for the length of a request, and a deploy may run
     * within one of a long process
     */
    #[Override]
    public function modificationTime(Owner $owner): ?DateTimeImmutable
    {
        $path = OwnerKind::Theme === $owner->kind
            ? self::codePath($owner) . '/' . self::THEME_MAIN_FILE
            : self::codePath($owner);

        clearstatcache(true, $path);

        // code that is not installed has no file at the path
        $time = is_file($path) ? filemtime($path) : false;

        return false === $time
            ? null
            : DateTimeImmutable::createFromTimestamp($time);
    }

    #[Override]
    public function path(Owner $owner): string
    {
        return OwnerKind::Theme === $owner->kind
            ? $owner->location
            : self::codePath($owner);
    }

    /**
     * the directory is named from the directory of the code as wordpress
     * loads it, or from where its links lead: code that registers
     * its directory by `__DIR__` names it by the real path of its file
     */
    #[Override]
    public function relativeDirectory(Owner $owner, string $directory): string
    {
        $directory = wp_normalize_path($directory);
        $loaded    = self::directoryOf($owner, self::codePath($owner));
        $real      = self::realDirectory($owner);

        foreach ([$loaded, $real] as $base) {
            if ($directory === $base || str_starts_with($directory, $base . '/')) {
                return RelativePath::between($base, $directory);
            }
        }

        $resolved = realpath($directory);

        return RelativePath::between(
            $real,
            false === $resolved ? $directory : wp_normalize_path($resolved),
        );
    }

    #[Override]
    public function absoluteDirectory(
        Owner $owner,
        string $relativeDirectory,
    ): string {
        return RelativePath::resolved(
            self::realDirectory($owner),
            $relativeDirectory,
        );
    }

    /**
     * what wordpress loads the owner's code from: the main file
     * of a plugin in the directory of plugins or, where it lies there,
     * of must-use plugins; the file of a must-use plugin;
     * the directory of a theme
     */
    private static function codePath(Owner $owner): string
    {
        return match ($owner->kind) {
            OwnerKind::MustUsePlugin => WPMU_PLUGIN_DIR . '/' . $owner->location,
            OwnerKind::Plugin        => (
                is_file(WP_PLUGIN_DIR . '/' . $owner->location)
                ? WP_PLUGIN_DIR
                : WPMU_PLUGIN_DIR
            ) . '/' . $owner->location,
            OwnerKind::Theme => wp_get_theme($owner->location)
                ->get_stylesheet_directory(),
        };
    }

    /**
     * the directory of the owner's code where its links lead,
     * whether a link stands for its directory or for its file;
     * where the code is gone, as wordpress would load it
     */
    private static function realDirectory(Owner $owner): string
    {
        $path = self::codePath($owner);
        $real = realpath($path);

        return self::directoryOf($owner, false === $real ? $path : $real);
    }

    /**
     * the directory of code at the path: the path of a theme,
     * the directory of the file of a plugin or of a must-use plugin
     */
    private static function directoryOf(Owner $owner, string $path): string
    {
        return untrailingslashit(
            wp_normalize_path(
                OwnerKind::Theme === $owner->kind ? $path : dirname($path),
            ),
        );
    }
}
