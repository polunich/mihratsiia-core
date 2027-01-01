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
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Request;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal reads a list the status of the network tells
 *           beside its migrations (`ReadNetworkStatus`),
 *           what a migrate run of the network would refuse
 *           or what it would apply, a page at a time,
 *           of the extensions the request names (`NamedExtensions`)
 */
final readonly class FetchNetworkStatusListHandler implements Handler
{
    /**
     * @param Closure(): ReadNetworkStatus $readNetworkStatus
     * @param Closure(Status): list<Refusal|StatusEntry> $list
     */
    public function __construct(
        private Closure $readNetworkStatus,
        private Closure $list,
    ) {}

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     * @throws LogicException when the route is declared with no page
     */
    #[Override]
    public function handle(Request $request): Response
    {
        $query = $request->collectionQuery;

        if (null === $query) {
            throw new LogicException(
                'a list of the status of the network is read a page at a time',
            );
        }

        $status = ($this->readNetworkStatus)()(
            NamedExtensions::inQuery($request->queryParameters),
        )->status;
        $page = NumberedRecord::listOf(($this->list)($status))->find(
            RequestQuery::ofNumbered($query),
        );

        return Response::page(new Slice($page->items, $page->totalCount));
    }
}
