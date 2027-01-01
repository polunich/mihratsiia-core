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
use Polunich\Mihratsiia\Core\Seed\Application\ReadOutcomes;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\KeptOutcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\OutcomeFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal the outcomes of the seeds of one job
 *
 * @implements CollectionReader<KeptOutcome>
 */
final readonly class OutcomeStore implements CollectionReader
{
    /**
     * @param Closure(): ReadOutcomes $readOutcomes
     */
    public function __construct(
        private Closure $readOutcomes,
    ) {}

    /**
     * the job is loaded before, so its id is one
     *
     * @throws NotFoundException when the job was deleted since
     * @throws DatabaseException
     * @throws LogicException when the outcomes are read below no job
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $job = $query->parent;

        if (null === $job) {
            throw new LogicException(
                'the outcomes of seeds are read below their job alone',
            );
        }

        $outcomes = ($this->readOutcomes)()(
            new JobId((int) $job->id),
            RequestQuery::of($query, OutcomeFields::all()),
        );

        return new Slice($outcomes->items, $outcomes->totalCount);
    }
}
