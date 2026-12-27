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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal what each migration came to in one run, read below the run,
 *           in the order they ended or the last first
 *
 * @implements CollectionReader<NumberedRecord<RunOutcome>>
 */
final readonly class OutcomeStore implements CollectionReader
{
    /**
     * @param Closure(): RunReader $read
     */
    public function __construct(
        private Closure $read,
    ) {}

    /**
     * the run is loaded before, so its id is one
     *
     * @throws DatabaseException
     * @throws LogicException when the outcomes are read below no run
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $run = $query->parent;

        if (null === $run) {
            throw new LogicException(
                'the outcomes are read below their run alone',
            );
        }

        $outcomes = ($this->read)()->outcomesOf(
            new RunId((int) $run->id),
            RequestQuery::ofNumbered(
                $query,
                static fn(string $id): int => PairIdCodec::numbers($id)[1],
            ),
        );

        return new Slice($outcomes->items, $outcomes->totalCount);
    }
}
