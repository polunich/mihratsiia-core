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

namespace Polunich\Mihratsiia\Core\Job\Domain\Kinds;

use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\Call;

/**
 * what a job was asked to cover and how, a class per kind with the data
 * of its kind alone
 *
 * @template-covariant A of object the answer a site's process gives the call
 *                                 of the job
 */
interface Parameters
{
    /**
     * the sites the job covers, every site wordpress does not block
     * where it is null (`SiteFields::covered()`)
     */
    public ?Filter $siteFilter { get; }

    /**
     * whether the job calls a site again whose work is not done,
     * as long as its calls move that work on;
     * a job that does not leaves such a site incomplete after its one call
     */
    public bool $callsSitesAgain { get; }

    /**
     * the name of the kind of the job (`Kind::name()`)
     */
    public function kind(): string;

    /**
     * the call that serves the job on one of its sites,
     * within the limits of the process the step runs in;
     * of the arguments, the call keeps only those its kind carries
     *
     * @return Call<A>
     */
    public function call(
        SiteId $siteId,
        Origin $origin,
        JobId $jobId,
        Limits $budget,
    ): Call;
}
