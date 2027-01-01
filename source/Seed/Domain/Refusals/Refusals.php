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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Refusals;

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the jobs of seeds did not run, and why: for each site of a job
 * the refusals its last call answered with, which go with the job
 *
 * @internal
 */
interface Refusals
{
    /**
     * keeps the refusals in the place of those of the site in the job,
     * all of them or none
     *
     * @param list<Refusal> $refusals no two of one subject
     *
     * @throws DatabaseException when the job did not reach the site, or is gone
     */
    public function replace(
        JobId $jobId,
        SiteId $siteId,
        array $refusals,
    ): void;

    /**
     * the refusals of a job a query of their fields (`RefusalFields`) keeps,
     * the id ending every sort
     *
     * @param SiteId|null $siteId null for those of every site
     *
     * @return Page<KeptRefusal> and how many there are
     *                           where they were asked to be counted
     *
     * @throws DatabaseException
     */
    public function page(JobId $jobId, ?SiteId $siteId, Query $query): Page;
}
