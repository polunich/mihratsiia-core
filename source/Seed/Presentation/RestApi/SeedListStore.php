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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\RestApi;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Seed\Application\ReadSeeds;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedList;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal one list of what the site of the request has of seeds, the seeds
 *           or the refusals, numbered in its order, read again
 *           with each request
 *
 * @template T
 *
 * @implements CollectionReader<NumberedRecord<T>>
 */
final readonly class SeedListStore implements CollectionReader
{
    /**
     * @param Closure(): ReadSeeds $readSeeds
     * @param Closure(SeedList): list<T> $list
     */
    public function __construct(
        private Closure $readSeeds,
        private Closure $list,
    ) {}

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $seeds = ($this->readSeeds)()(new SeedSelection(
            NamedExtensions::inQuery($query->queryParameters),
        ));
        $page = NumberedRecord::listOf(($this->list)($seeds))->find(
            RequestQuery::ofNumbered($query),
        );

        return new Slice($page->items, $page->totalCount);
    }
}
