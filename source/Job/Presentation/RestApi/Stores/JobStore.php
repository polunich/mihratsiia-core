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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Stores;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\JobFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\LoadRequest;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal the jobs of the network, the newest first by default,
 *           sorted and filtered by the fields the type opens in the query
 *           itself (`JobFields`)
 *
 * @implements CollectionReader<View>
 * @implements ResourceLoader<View>
 */
final readonly class JobStore implements CollectionReader, ResourceLoader
{
    /**
     * @param Closure(): Reader $read
     */
    public function __construct(
        private Closure $read,
    ) {}

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $jobs = ($this->read)()->page(
            RequestQuery::of($query, JobFields::all()),
        );

        self::primeNames($jobs->items);

        return new Slice($jobs->items, $jobs->totalCount);
    }

    /**
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    #[Override]
    public function load(LoadRequest $request): array
    {
        $views = array_map($this->viewOf(...), $request->ids);

        self::primeNames(array_values(array_filter($views)));

        return $views;
    }

    /**
     * the job of an id; an id below the first job id,
     * which the digits of the route allow, names no job
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function viewOf(string $id): ?View
    {
        if ((int) $id < JobId::MINIMUM) {
            return null;
        }

        return ($this->read)()->find(new JobId((int) $id));
    }

    /**
     * @param list<View> $views
     */
    private static function primeNames(array $views): void
    {
        UserName::prime(array_map(
            static fn(View $view): int => $view->job->origin->userId,
            $views,
        ));
    }
}
