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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;

/**
 * the plugins, must-use plugins and themes of the installation,
 * the files wordpress loads them from
 */
interface InstalledCode
{
    /**
     * @param string $path the file or directory the extension's factory took:
     *                     a plugin's main file, a file of a must-use plugin,
     *                     a theme's directory name
     *
     * @throws InvalidExtensionException when the path names no plugin,
     *                                   must-use plugin or theme of the kind
     *                                   installed where wordpress loads it from
     */
    public function owner(
        ExtensionId $extensionId,
        OwnerKind $kind,
        string $path,
    ): Owner;

    /**
     * the plugin, must-use plugin or theme of the kind that the path names,
     * as `owner()` locates it, whether or not an extension registers it;
     * null where none of the kind is installed there
     *
     * @param string $path a plugin's main file, a file of a must-use plugin,
     *                     a theme's directory name
     */
    public function installedOwner(OwnerKind $kind, string $path): ?Owner;

    /**
     * whether the owner's files are where wordpress loads them from
     */
    public function isInstalled(Owner $owner): bool;

    /**
     * when the main file of the owner's code was last written: the main
     * file of a plugin, the file of a must-use plugin, the stylesheet
     * (`style.css`) of a theme, where its links lead. a release of the code
     * writes it, unless the deploy keeps the times of the files;
     * null where the code is not installed or the time cannot be read
     */
    public function modificationTime(Owner $owner): ?DateTimeImmutable;

    /**
     * the path that names the owner as `owner()` takes it: the main file
     * of a plugin or the file of a must-use plugin where wordpress loads it
     * from, the directory name of a theme
     */
    public function path(Owner $owner): string;

    /**
     * the directory as it is named from the directory of the owner's code,
     * that of the main file of a plugin,
     * of the file of a must-use plugin or of a theme:
     * its path below it, behind a `..` for each directory it lies outside of.
     * a release of the code deployed
     * into another directory names its directories the same
     *
     * @param string $directory an absolute path
     */
    public function relativeDirectory(Owner $owner, string $directory): string;

    /**
     * the absolute path of a directory that `relativeDirectory()` named
     * from the owner's code, where that code is now
     */
    public function absoluteDirectory(
        Owner $owner,
        string $relativeDirectory,
    ): string;
}
