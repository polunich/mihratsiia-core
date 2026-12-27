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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

/**
 * whose rows of the ledger a call takes, as the network of the process
 * sees them; every row is in one of the three
 *
 * @internal
 */
enum Scope
{
    /**
     * the rows of the installation, which its networks share
     */
    case Installation;

    /**
     * the rows of the network and of its sites and, in a process of the main
     * network, those of the networks and the sites that are gone
     */
    case Network;

    /**
     * the rows of the other networks and of their sites
     */
    case OtherNetworks;
}
