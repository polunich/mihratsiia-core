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
 * what the status of a site refuses, read below the site,
 * as a process of that site reads it (`MigrationStore`):
 * the migrations leave out an extension that is refused
 *
 * @internal
 *
 * @implements CollectionReader<NumberedRecord<Refusal>>
 */
final readonly class RefusalStore implements CollectionReader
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
     * @throws LogicException when the refusals are read below no site
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $site = $query->parent;

        if (null === $site) {
            throw new LogicException(
                'the refusals are read below their site alone',
            );
        }

        $status = ($this->gatherStatus)()->ofSite(
            new SiteId((int) $site->id),
        );
        $refusals = NumberedRecord::listOf($status->refusals)->find(
            RequestQuery::ofNumbered($query),
        );

        return new Slice($refusals->items, $refusals->totalCount);
    }
}
