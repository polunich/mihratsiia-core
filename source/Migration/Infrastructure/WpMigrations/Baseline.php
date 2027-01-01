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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * names the table a baseline is read from: the one the runner
 * of `deliciousbrains/wp-migrations` keeps the migrations it ran in,
 * for an extension that leaves that runner (`Extension::withBaseline()`).
 * the runner makes its table under the prefix of the site it runs on,
 * so the factory tells what a row of the table stands for
 *
 * @api
 */
final class Baseline
{
    /**
     * the name the runner gives its table
     */
    private const string TABLE = 'dbrns_migrations';

    private const string NAME_COLUMN = 'name';

    private const string TIME_COLUMN = 'date_ran';

    private function __construct() {}

    /**
     * the runner ran on each site: each site has a table of its own,
     * under the prefix of that site, and a row tells of the site of its table
     *
     * @param string $table the name of the table without the prefix:
     *                      `dbrns_migrations` unless code of the site
     *                      gave the runner another
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public static function ofEachSite(string $table = self::TABLE): HistoryTable
    {
        return self::of(TargetKind::Site, $table);
    }

    /**
     * the runner ran on the main site alone, for the whole network:
     * the table under the prefix of the installation tells of the network.
     * every network of the installation reads the same rows
     *
     * @param string $table the name of the table without the prefix:
     *                      `dbrns_migrations` unless code of the site
     *                      gave the runner another
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public static function ofNetwork(string $table = self::TABLE): HistoryTable
    {
        return self::of(TargetKind::Network, $table);
    }

    /**
     * the runner ran on the main site alone, for the whole installation:
     * the table under the prefix of the installation tells of it
     *
     * @param string $table the name of the table without the prefix:
     *                      `dbrns_migrations` unless code of the site
     *                      gave the runner another
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public static function ofInstallation(
        string $table = self::TABLE,
    ): HistoryTable {
        return self::of(TargetKind::Installation, $table);
    }

    private static function of(
        TargetKind $targetKind,
        string $table,
    ): HistoryTable {
        return new HistoryTable(
            $targetKind,
            $table,
            self::NAME_COLUMN,
            self::TIME_COLUMN,
        );
    }
}
