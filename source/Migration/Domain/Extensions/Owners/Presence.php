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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * where an extension is active, which is where its site migrations apply.
 * wordpress loads must-use plugins, then plugins, then the theme,
 * each from its own directory (`wp-settings.php`); `loadOrder()` keeps
 * that order for extensions that declare nothing about each other.
 * a plugin whose file lies
 * in the directory of must-use plugins keeps the rank of plugins, as the loader
 * that loads it there decides when it does; `Extension::$after` orders it
 */
interface Presence
{
    public function covers(SiteId $siteId, Presences $presences): bool;

    public function loadOrder(): int;

    /**
     * the kind of code that registers the extension
     */
    public function ownerKind(): OwnerKind;

    /**
     * what the factory of the extension took to name that code:
     * the file of a plugin or of a must-use plugin,
     * the directory name of a theme
     */
    public function path(): string;
}
