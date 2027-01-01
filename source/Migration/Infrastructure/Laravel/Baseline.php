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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * names the table a baseline is read from: the one laravel's migrator
 * keeps the migrations it ran in, for an extension that leaves
 * that migrator (`Extension::withBaseline()`).
 * the migrator makes its table under the prefix of its connection,
 * so the factory tells which prefix that was
 * and what a row of the table stands for
 *
 * @api
 */
final class Baseline
{
    /**
     * the name laravel gives the table where its configuration names none
     */
    private const string TABLE = 'migrations';

    private const string NAME_COLUMN = 'migration';

    private function __construct() {}

    /**
     * the connection had the prefix of the site it ran on:
     * each site has a table of its own, under the prefix of that site,
     * and a row tells of the site of its table
     *
     * @param string $table the name of the table without the prefix,
     *                      as the configuration of the migrator names it:
     *                      `migrations` where it names none
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public static function ofEachSite(string $table = self::TABLE): HistoryTable
    {
        return self::of(TargetKind::Site, $table);
    }

    /**
     * the connection had the prefix of the installation, and the migrator
     * ran for the whole network: its table tells of the network.
     * every network of the installation reads the same rows
     *
     * @param string $table the name of the table without the prefix,
     *                      as the configuration of the migrator names it:
     *                      `migrations` where it names none
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public static function ofNetwork(string $table = self::TABLE): HistoryTable
    {
        return self::of(TargetKind::Network, $table);
    }

    /**
     * the connection had the prefix of the installation, and the migrator
     * ran for the whole installation: its table tells of it
     *
     * @param string $table the name of the table without the prefix,
     *                      as the configuration of the migrator names it:
     *                      `migrations` where it names none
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
        return new HistoryTable($targetKind, $table, self::NAME_COLUMN);
    }
}
