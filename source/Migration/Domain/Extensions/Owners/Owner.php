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

/**
 * the plugin, must-use plugin or theme an extension belongs to,
 * by the location wordpress itself keeps it under:
 * a plugin's basename, as `plugin_basename()` gives it
 * from the directory of plugins or of must-use plugins;
 * the path of a must-use plugin's file below the directory
 * of must-use plugins; a theme's directory name.
 * never an absolute path, which moving a site changes
 *
 * @api
 */
final readonly class Owner
{
    public function __construct(
        public OwnerKind $kind,
        public string $location,
    ) {}

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind
            && $this->location === $other->location;
    }
}
