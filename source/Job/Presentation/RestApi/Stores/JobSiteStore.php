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
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteFields;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\LoadRequest;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * @internal the sites the jobs reached, as each job reached them:
 *           those of one job, read below it,
 *           in the order the job claimed them or the latest first;
 *           `conclusion` keeps the sites that came to it,
 *           null those whose first call runs.
 *           a job may reach every site of a large network, so the query
 *           reads the window alone. one site of a job is loaded by its id,
 *           `<job>~<site>`, the parent of what the modules read below it;
 *           a site the job did not reach is no site of the job,
 *           so it is not found
 *
 * @implements CollectionReader<JobSite>
 * @implements ResourceLoader<JobSite>
 */
final readonly class JobSiteStore implements CollectionReader, ResourceLoader
{
    /**
     * @param Closure(): Reader $read
     */
    public function __construct(
        private Closure $read,
    ) {}

    /**
     * the job is loaded before, so its id is one
     *
     * @throws DatabaseException
     * @throws LogicException when the sites are read below no job
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $job = $query->parent;

        if (null === $job) {
            throw new LogicException(
                'the sites of a job are read below the job alone',
            );
        }

        $sites = ($this->read)()->sitesOf(
            new JobId((int) $job->id),
            RequestQuery::of(
                $query,
                JobSiteFields::all(),
                static fn(string $id): int => PairIdCodec::numbers($id)[1],
            ),
        );

        return new Slice($sites->items, $sites->totalCount);
    }

    /**
     * a site below the first site id, which the pair id of the route allows,
     * names no site of a job
     *
     * @throws DatabaseException
     */
    #[Override]
    public function load(LoadRequest $request): array
    {
        return array_map($this->find(...), $request->ids);
    }

    /**
     * @throws DatabaseException
     */
    private function find(string $id): ?JobSite
    {
        [$jobNumber, $siteNumber] = PairIdCodec::numbers($id);

        if ($jobNumber < JobId::MINIMUM || $siteNumber < SiteId::MINIMUM) {
            return null;
        }

        return ($this->read)()->siteOf(
            new JobId($jobNumber),
            new SiteId($siteNumber),
        );
    }
}
