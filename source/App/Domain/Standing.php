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

namespace Polunich\Mihratsiia\Core\App\Domain;

/**
 * what the selection made of a copy of the core
 *
 * @api
 */
enum Standing: string
{
    /**
     * the copy that runs: its classes are the core's in this process
     */
    case Selected = 'selected';
    /**
     * a tool moved its classes into another namespace,
     * so it never runs: a site runs the core under its own namespace alone
     */
    case Prefixed            = 'prefixed';
    case NeedsNewerPhp       = 'needs a newer php';
    case NeedsNewerWordPress = 'needs a newer wordpress';
    /**
     * the site can run it, and runs a copy of a version as new or newer
     */
    case Superseded = 'superseded';
    /**
     * newer than the copy that runs, registered after the selection,
     * as a plugin is on the request that activates it;
     * it is selected on the next request
     */
    case RegisteredLate = 'registered late';
}
