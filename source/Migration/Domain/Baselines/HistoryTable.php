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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Baselines;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * the table in which another runner kept the migrations it applied,
 * for an extension that leaves that runner: what the table names is taken
 * as applied and not run again. the table is read each time it is needed
 * until the extension has a record of its own here, and never after.
 * where each site has a table, a site reads its own alone,
 * and the first migrate run of the network reads those of all its sites
 * and records them.
 * of its rows, those count that name a migration the extension ships
 * or declares removed, of the kind of target the table stands for:
 * a runner may keep the migrations of several plugins in one table.
 * a migration the table names more than once counts once,
 * applied at the earliest time its rows tell.
 * a table is declared by the class of its runner
 *
 * @api
 */
final readonly class HistoryTable
{
    /**
     * @internal
     *
     * @param TargetKind $targetKind what a row tells of: with a site,
     *                               each site has a table of its own,
     *                               under the prefix of that site;
     *                               with the network or the installation,
     *                               one table under the prefix
     *                               of the installation tells of it
     * @param string $name the name of the table without the prefix
     * @param string $nameColumn the column that holds the name
     *                           of a migration, its file name without `.php`
     * @param string|null $timeColumn the column that holds
     *                                when the migration was applied, in UTC;
     *                                null where the table keeps no time
     *
     * @throws InvalidArgumentException when the name is empty:
     *                                  the prefix alone names no table
     */
    public function __construct(
        /**
         * @internal
         */
        public TargetKind $targetKind,
        /**
         * @internal
         */
        public string $name,
        /**
         * @internal
         */
        public string $nameColumn,
        /**
         * @internal
         */
        public ?string $timeColumn = null,
    ) {
        if ('' === $name) {
            throw new InvalidArgumentException(
                'a history table has a name, "" given',
            );
        }
    }
}
