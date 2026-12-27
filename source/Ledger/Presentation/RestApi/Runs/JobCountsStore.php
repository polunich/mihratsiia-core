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

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoadRequest;

/**
 * what the runs came to below each job of a page, or each site of a job
 * of a page, which the relationship `migrationCounts` points at,
 * read for every parent of the page in one query:
 * none for a job or a site no run ran for
 *
 * @internal
 *
 * @implements RelatedLoader<JobCountsResource>
 */
final readonly class JobCountsStore implements RelatedLoader
{
    /**
     * @param bool $isOfSites whether the parents are sites of jobs,
     *                        as `jobId~siteId`, rather than jobs
     */
    private function __construct(
        private RunReader $runReader,
        private bool $isOfSites,
    ) {}

    public static function ofJobs(RunReader $runReader): self
    {
        return new self($runReader, isOfSites: false);
    }

    public static function ofJobSites(RunReader $runReader): self
    {
        return new self($runReader, isOfSites: true);
    }

    /**
     * @throws DatabaseException
     */
    #[Override]
    public function loadRelated(RelatedLoadRequest $request): array
    {
        return $this->isOfSites
            ? $this->countsOfSites($request->parentIds)
            : $this->countsOfJobs($request->parentIds);
    }

    /**
     * a parent id below the first job id, which the digits of the route allow,
     * names no job
     *
     * @param non-empty-list<string> $parentIds
     *
     * @return list<list<JobCountsResource>>
     *
     * @throws DatabaseException
     */
    private function countsOfJobs(array $parentIds): array
    {
        $values = array_map('intval', $parentIds);
        $loaded = $this->runReader->countsOfJobs(
            array_map(
                static fn(int $value): JobId => new JobId($value),
                array_values(
                    array_filter(
                        $values,
                        static fn(int $value): bool => $value >= JobId::MINIMUM,
                    ),
                ),
            ),
        );

        $resources = [];

        foreach ($values as $value) {
            if (! isset($loaded[$value])) {
                $resources[] = [];

                continue;
            }

            $resources[] = [
                new JobCountsResource(new JobId($value), null, $loaded[$value]),
            ];
        }

        return $resources;
    }

    /**
     * @param non-empty-list<string> $parentIds
     *
     * @return list<list<JobCountsResource>>
     *
     * @throws DatabaseException
     */
    private function countsOfSites(array $parentIds): array
    {
        $pairs  = array_map(PairIdCodec::numbers(...), $parentIds);
        $loaded = $this->runReader->countsOfJobSites(
            array_map(
                static fn(array $pair): array
                    => [new JobId($pair[0]), new SiteId($pair[1])],
                $pairs,
            ),
        );

        $resources = [];

        foreach ($pairs as [$jobId, $siteId]) {
            if (! isset($loaded[$jobId][$siteId])) {
                $resources[] = [];

                continue;
            }

            $resources[] = [
                new JobCountsResource(
                    new JobId($jobId),
                    new SiteId($siteId),
                    $loaded[$jobId][$siteId],
                ),
            ];
        }

        return $resources;
    }
}
