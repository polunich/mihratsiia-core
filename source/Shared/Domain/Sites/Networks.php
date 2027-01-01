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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Sites;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the networks of the installation. a process serves one of them,
 * the network wordpress loaded it for, and acts on the sites
 * and the records of that network alone; code that switches the network
 * while the process runs changes nothing of it
 */
interface Networks
{
    /**
     * the network this process serves
     */
    public function servedId(): NetworkId;

    /**
     * the main network of the installation, to which falls what no network
     * of it has any longer: the records of a network that is gone
     */
    public function mainId(): NetworkId;

    /**
     * whether the network this process serves is that of the site;
     * it is none of a site that does not exist
     */
    public function servesNetworkOf(SiteId $siteId): bool;

    /**
     * the network the site names as its own, whether or not that network
     * still exists; null for a site that names none or does not exist
     */
    public function ofSite(SiteId $siteId): ?NetworkId;

    /**
     * @return list<NetworkId> every network of the installation, lowest first
     *
     * @throws DatabaseException
     */
    public function ids(): array;
}
