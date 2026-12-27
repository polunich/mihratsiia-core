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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\ParentScope;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\LoadRequest;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal the runs of the history by number,
 *           the newest first unless the sort asks otherwise: all of them,
 *           one by its id, or those a to-many relationship of another type
 *           points at, of one job, of one site or of both (`RunScope`)
 *
 * @implements CollectionReader<Run>
 * @implements ResourceLoader<Run>
 */
final readonly class RunStore implements CollectionReader, ResourceLoader
{
    /**
     * @param Closure(): RunReader $read
     * @param array<
     *     string,
     *     array<string, Closure(string): RunScope>,
     * > $scopes by the type of the resource and the name of its relationship,
     *           the runs the id of the resource names
     */
    public function __construct(
        private Closure $read,
        private array $scopes,
    ) {}

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws LogicException when no scope is given for the relationship read
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $scope = null === $query->parent
            ? new RunScope(null, null)
            : $this->scopeOf($query->parent);
        $runs = ($this->read)()->page(
            $scope->jobId,
            $scope->siteId,
            RequestQuery::of($query, RunFields::all()),
        );

        self::primeNames($runs->items);

        return new Slice($runs->items, $runs->totalCount);
    }

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    #[Override]
    public function load(LoadRequest $request): array
    {
        $runs = array_map($this->runOf(...), $request->ids);

        self::primeNames(array_values(array_filter($runs)));

        return $runs;
    }

    /**
     * the run of an id; an id below the first run id,
     * which the digits of the route allow, names no run
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function runOf(string $id): ?Run
    {
        if ((int) $id < RunId::MINIMUM) {
            return null;
        }

        return ($this->read)()->find(new RunId((int) $id));
    }

    /**
     * @param list<Run> $runs
     */
    private static function primeNames(array $runs): void
    {
        UserName::prime(array_map(
            static fn(Run $run): int => $run->origin->userId,
            $runs,
        ));
    }

    /**
     * @throws LogicException when no scope is given for the relationship
     */
    private function scopeOf(ParentScope $parent): RunScope
    {
        $scope = $this->scopes[$parent->type][$parent->relationship] ?? null;

        if (null === $scope) {
            throw new LogicException(
                sprintf(
                    'the relationship %s of the type %s points at the runs, and no scope of them is given for it',
                    $parent->relationship,
                    $parent->type,
                ),
            );
        }

        return $scope($parent->id);
    }
}
