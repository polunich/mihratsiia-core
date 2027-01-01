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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries;

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;

/**
 * the rows of the core's tables that the network of the process reads
 * and changes, as conditions of a statement.
 * the tables serve every network of the installation, and a row belongs
 * to a network in one of two ways: it names the network itself (`ofNetwork()`),
 * or a site (`ofSite()`), whose network wordpress alone keeps,
 * as a site may move to another network past the actions of wordpress
 */
final readonly class NetworkScope
{
    public function __construct(
        private Connection $connection,
        private CoreTables $coreTables,
        private Networks $networks,
        private Sites $sites,
    ) {}

    /**
     * the condition that the column names a site of the network or,
     * in a process of the main one, a site that is gone
     *
     * @param literal-string $column
     */
    public function ofSite(string $column): Fragment
    {
        $table = $this->coreTables->sites();

        // a single site is the whole main network: any other site is gone
        if (null === $table) {
            return new Fragment('1 = 1');
        }

        $servedId = $this->networks->servedId()->value;

        if ($this->isMain()) {
            return new Fragment(
                $column . ' NOT IN (SELECT `other_site`.`blog_id`'
                    . ' FROM %i AS `other_site`'
                    . ' WHERE `other_site`.`site_id` <> %d)',
                [$table, $servedId],
            );
        }

        return new Fragment(
            $column . ' IN (SELECT `network_site`.`blog_id`'
                . ' FROM %i AS `network_site`'
                . ' WHERE `network_site`.`site_id` = %d)',
            [$table, $servedId],
        );
    }

    /**
     * the condition that the column names a site that is gone,
     * which is of the main network: in a process of another one it keeps none
     *
     * @param literal-string $column
     */
    public function ofGoneSite(string $column): Fragment
    {
        $table = $this->coreTables->sites();

        if (null === $table) {
            return new Fragment(
                $column . ' <> %d',
                [$this->sites->servedId()->value],
            );
        }

        if (! $this->isMain()) {
            return new Fragment('1 = 0');
        }

        return new Fragment(
            $column . ' NOT IN (SELECT `kept_site`.`blog_id`'
                . ' FROM %i AS `kept_site`)',
            [$table],
        );
    }

    /**
     * whether every site of the installation is of the network, so that a read
     * of many rows may leave `ofSite()` out
     *
     * @throws DatabaseException
     */
    public function hasEverySite(): bool
    {
        $table = $this->coreTables->sites();

        return null === $table
            || null === $this->connection->value(
                $this->connection->prepare(new Fragment(
                    'SELECT 1 FROM %i WHERE `site_id` <> %d LIMIT 1',
                    [$table, $this->networks->servedId()->value],
                )),
            );
    }

    /**
     * the condition that the column names the network or,
     * in a process of the main one, a network that is gone.
     * it is one for rows another condition finds, as their id:
     * a key that begins with the column does not serve it (`ofNetworkIn()`)
     *
     * @param literal-string $column
     */
    public function ofNetwork(string $column): Fragment
    {
        $isCurrent = new Fragment(
            $column . ' = %d',
            [$this->networks->servedId()->value],
        );

        if (! $this->isMain()) {
            return $isCurrent;
        }

        return Fragment::joined(
            '',
            '(',
            $isCurrent,
            ' OR ',
            $this->ofGoneNetwork($column),
            ')',
        );
    }

    /**
     * the condition that the column names a network that is gone,
     * which is read by the main one: in a process of another it keeps none
     *
     * @param literal-string $column
     */
    public function ofGoneNetwork(string $column): Fragment
    {
        if (! $this->isMain()) {
            return new Fragment('1 = 0');
        }

        $table = $this->coreTables->networks();

        if (null === $table) {
            return new Fragment(
                $column . ' <> %d',
                [$this->networks->servedId()->value],
            );
        }

        return new Fragment(
            $column . ' NOT IN (SELECT `network`.`id` FROM %i AS `network`)',
            [$table],
        );
    }

    /**
     * the same condition for a list of the rows of a table, which names
     * the networks by their ids, so that a key of the table that begins
     * with the column serves it
     *
     * @param string $table a table with a column `network_id`,
     *                      the first of a key
     *
     * @throws DatabaseException
     */
    public function ofNetworkIn(string $table): Fragment
    {
        $ids = $this->networkIdsIn($table);

        return new Fragment(
            '`network_id` IN (' . Connection::placeholders($ids) . ')',
            $ids,
        );
    }

    /**
     * whether the network of the process is the main one, which has the rows
     * of the networks that are gone too
     */
    private function isMain(): bool
    {
        return $this->networks->mainId()->equals($this->networks->servedId());
    }

    /**
     * @return non-empty-list<int> the network of the process first
     *
     * @throws DatabaseException
     */
    private function networkIdsIn(string $table): array
    {
        $current = $this->networks->servedId()->value;

        if (! $this->isMain()) {
            return [$current];
        }

        $existing = array_map(
            static fn(NetworkId $networkId): int => $networkId->value,
            $this->networks->ids(),
        );
        $recorded = array_map(
            static fn(Row $row): int => $row->integer('network_id'),
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT DISTINCT `network_id` FROM %i',
                [$table],
            ))),
        );

        return [$current, ...array_values(array_diff($recorded, $existing))];
    }
}
