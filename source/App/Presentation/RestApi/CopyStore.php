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

namespace Polunich\Mihratsiia\Core\App\Presentation\RestApi;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\App\Application\CopyView;
use Polunich\Mihratsiia\Core\App\Application\ReadCopies;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal the copies of the core as the process that serves the request
 *           sees them, numbered in the order they registered
 *
 * @implements CollectionReader<NumberedRecord<CopyView>>
 */
final readonly class CopyStore implements CollectionReader
{
    /**
     * @param Closure(): ReadCopies $readCopies
     */
    public function __construct(
        private Closure $readCopies,
    ) {}

    /**
     * @throws DatabaseException
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $copies = ($this->readCopies)()(RequestQuery::ofNumbered($query));

        return new Slice($copies->items, $copies->totalCount);
    }
}
