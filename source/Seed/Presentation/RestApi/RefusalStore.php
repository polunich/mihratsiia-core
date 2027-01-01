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
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Seed\Application\ReadRefusals;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\KeptRefusal;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\RefusalFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\ParentScope;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal the refusals one job keeps of seeds, on every site of it
 *           or on the one it is read below
 *
 * @implements CollectionReader<KeptRefusal>
 */
final readonly class RefusalStore implements CollectionReader
{
    /**
     * @param Closure(): ReadRefusals $readRefusals
     */
    public function __construct(
        private Closure $readRefusals,
    ) {}

    /**
     * the job or its site is loaded before, so its id is one
     *
     * @throws NotFoundException when the job was deleted since
     * @throws DatabaseException
     * @throws LogicException when the refusals are read below
     *                        neither a job nor a site of one
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        [$jobId, $siteId] = self::scope($query->parent);

        $refusals = ($this->readRefusals)()(
            $jobId,
            $siteId,
            RequestQuery::of($query, RefusalFields::all()),
        );

        return new Slice($refusals->items, $refusals->totalCount);
    }

    /**
     * @return array{JobId, SiteId|null}
     *
     * @throws LogicException
     */
    private static function scope(?ParentScope $parent): array
    {
        if ('jobs' === $parent?->type) {
            return [new JobId((int) $parent->id), null];
        }

        if ('jobSites' === $parent?->type) {
            [$jobNumber, $siteNumber] = PairIdCodec::numbers($parent->id);

            return [new JobId($jobNumber), new SiteId($siteNumber)];
        }

        throw new LogicException(
            'the refusals of a job of seeds are read below the job or a site of it alone',
        );
    }
}
