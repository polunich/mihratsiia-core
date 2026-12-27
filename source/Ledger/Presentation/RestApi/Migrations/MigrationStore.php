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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntryFields;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * the migrations of the installation, of the network and of one site,
 * read below the site, as a process of that site reads them:
 * those of the extensions its plugins and theme register.
 * a site that loads other code than this request is read by a loopback request
 * to it. the whole status of a site is computed before the filter applies,
 * so the site, not the filter, bounds the work
 *
 * @internal
 *
 * @implements CollectionReader<RegisteredMigration>
 */
final readonly class MigrationStore implements CollectionReader
{
    /**
     * @param Closure(): GatherStatus $gatherStatus
     */
    public function __construct(
        private Closure $gatherStatus,
    ) {}

    /**
     * the site is loaded before, so its id is one
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     * @throws UnreachedException
     * @throws LogicException when the migrations are read below no site
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $site = $query->parent;

        if (null === $site) {
            throw new LogicException(
                'the migrations are read below their site alone',
            );
        }

        $siteId     = new SiteId((int) $site->id);
        $migrations = ($this->gatherStatus)()
            ->ofSite($siteId)
            ->page(
                self::query($query),
                RegisteredMigration::by($siteId),
            )
            ->migrations;

        return new Slice($migrations->items, $migrations->totalCount);
    }

    /**
     * the query of the migrations a request asks for; the id of the resource
     * is that of the migration on its target as it is (`EntryId::key()`)
     */
    public static function query(CollectionQuery $query): Query
    {
        return RequestQuery::of(
            $query,
            StatusEntryFields::all(),
            static fn(string $id): string => $id,
        );
    }
}
