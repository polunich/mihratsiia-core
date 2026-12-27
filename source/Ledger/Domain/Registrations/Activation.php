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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

/**
 * where the code that registers an extension on a site runs
 *
 * @internal
 */
enum Activation: string
{
    /**
     * on every site of the network: a must-use plugin, a plugin activated
     * on the network or loaded from the directory of must-use plugins
     */
    case Network = 'network';

    /**
     * on the site, which activated the plugin or chose the theme
     */
    case Site = 'site';

    /**
     * on neither: other code registers the extension in its name,
     * and its migrations of the site do not apply there
     */
    case None = 'none';
}
