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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Sites;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;

/**
 * the networks as wordpress keeps them. the ids are read from the table itself,
 * not by `get_networks()`: a persistent object cache may keep a list
 * from before a network was added past the functions of wordpress,
 * and the records of a network the list leaves out would be taken
 * for those of one that is gone
 */
final readonly class WordPressNetworks implements Networks
{
    /**
     * @param NetworkId $servedId the network wordpress loaded the process
     *                            for, read as the core boots
     */
    public function __construct(
        private NetworkId $servedId,
        private Connection $connection,
        private CoreTables $coreTables,
    ) {}

    #[Override]
    public function servedId(): NetworkId
    {
        return $this->servedId;
    }

    #[Override]
    public function mainId(): NetworkId
    {
        return new NetworkId(get_main_network_id());
    }

    #[Override]
    public function servesNetworkOf(SiteId $siteId): bool
    {
        return $this->ofSite($siteId)?->equals($this->servedId) ?? false;
    }

    #[Override]
    public function ofSite(SiteId $siteId): ?NetworkId
    {
        if (! is_multisite()) {
            return get_current_blog_id() === $siteId->value
                ? $this->servedId
                : null;
        }

        $networkId = (int) get_site($siteId->value)?->network_id;

        return $networkId < NetworkId::MINIMUM
            ? null
            : new NetworkId($networkId);
    }

    /**
     * @throws DatabaseException
     */
    #[Override]
    public function ids(): array
    {
        $table = $this->coreTables->networks();

        if (null === $table) {
            return [$this->servedId];
        }

        return array_map(
            static fn(Row $row): NetworkId
                => new NetworkId($row->integer('id')),
            $this->connection->rows($this->connection->prepare(new Fragment(
                'SELECT `id` FROM %i ORDER BY `id`',
                [$table],
            ))),
        );
    }
}
