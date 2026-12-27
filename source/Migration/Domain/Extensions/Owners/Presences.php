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

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * which plugins and themes the sites of the network of the process run
 */
interface Presences
{
    /**
     * @param string $pluginFile the plugin's main file
     *
     * @return bool whether the site runs the plugin:
     *              activated on the site or on the network, or loaded
     *              as a must-use plugin from that directory
     */
    public function isPluginActive(string $pluginFile, SiteId $siteId): bool;

    /**
     * @param string $directory the theme's directory name
     *
     * @return bool whether the site runs the theme: as its theme,
     *              or as the parent of its theme
     */
    public function isThemeActive(string $directory, SiteId $siteId): bool;

    /**
     * whether every site of the network runs the code of the owner:
     * a must-use plugin, and a plugin activated on the network or loaded
     * as a must-use plugin from that directory; never a theme,
     * which each site chooses for itself
     */
    public function isNetworkWide(Owner $owner): bool;

    /**
     * when the code of the owner was activated for the whole network,
     * since when every site runs it; null where it is not activated so:
     * a must-use plugin and a plugin loaded as one are activated
     * at no moment, and a theme by each site for itself
     */
    public function networkActivationTime(Owner $owner): ?DateTimeImmutable;

    /**
     * the sites among those given that run the code of the owner:
     * each of them where it runs on every site (`isNetworkWide()`),
     * otherwise those that activated the plugin, or chose the theme
     * or a theme whose parent it is
     *
     * @param list<SiteId> $siteIds sites of the network
     *
     * @return list<SiteId> in the order given
     *
     * @throws DatabaseException
     */
    public function sitesRunning(Owner $owner, array $siteIds): array;
}
