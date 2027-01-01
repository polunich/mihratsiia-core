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
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * a list the status of a site tells beside its migrations,
 * what a migrate run would refuse or what it would apply,
 * read below the site as a process of that site reads it (`MigrationStore`),
 * of the extensions the request names (`NamedExtensions`)
 *
 * @internal
 *
 * @template T of Refusal|StatusEntry
 *
 * @implements CollectionReader<NumberedRecord<T>>
 */
final readonly class StatusListStore implements CollectionReader
{
    /**
     * @param Closure(): GatherStatus $gatherStatus
     * @param Closure(Status): list<T> $list
     */
    public function __construct(
        private Closure $gatherStatus,
        private Closure $list,
    ) {}

    /**
     * the site is loaded before, so its id is one
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     * @throws UnreachedException
     * @throws LogicException when the list is read below no site
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $site = $query->parent;

        if (null === $site) {
            throw new LogicException(
                'a list of the status is read below its site alone',
            );
        }

        $status = ($this->gatherStatus)()->ofSite(
            new SiteId((int) $site->id),
            NamedExtensions::inQuery($query->queryParameters),
        );
        $page = NumberedRecord::listOf(($this->list)($status))->find(
            RequestQuery::ofNumbered($query),
        );

        return new Slice($page->items, $page->totalCount);
    }
}
