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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Targets;

/**
 * what a migration changes,
 * decided by the directory its file sits in, from the widest to the narrowest.
 * a single site is the one site of one network,
 * which is the whole installation.
 * a minor version may add a case,
 * so code outside that matches on one keeps a `default` arm
 *
 * @api
 */
enum TargetKind: string
{
    /**
     * once for the installation: what its networks share,
     * as a table without the prefix of a site
     */
    case Installation = 'installation';

    /**
     * once for each network: what the sites of one share,
     * as an option of the network
     */
    case Network = 'network';

    /**
     * once for each site where the extension is active
     */
    case Site = 'site';

    /**
     * the kinds that belong to no site, in the order a migrate run takes them
     *
     * @internal
     *
     * @return non-empty-list<self>
     */
    public static function aboveSites(): array
    {
        return [self::Installation, self::Network];
    }

    /**
     * how far below the installation the kind lies: a migrate run goes down
     * the kinds, and a rollback up
     *
     * @internal
     */
    public function depth(): int
    {
        return match ($this) {
            self::Installation => 0,
            self::Network      => 1,
            self::Site         => 2,
        };
    }
}
