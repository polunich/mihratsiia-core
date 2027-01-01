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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Outcomes;

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;

/**
 * the outcomes of the seeds: one for each seed, target and job,
 * which is deleted with its job.
 * one process changes those of a target at a time,
 * the one that holds the lock of the network
 *
 * @internal
 */
interface Outcomes
{
    /**
     * keeps the outcome of a seed the job runs on the target
     * for the first time
     *
     * @throws DatabaseException when the job is gone, or one of the seed
     *                           on the target was added before
     */
    public function add(JobId $jobId, Outcome $outcome): void;

    /**
     * keeps the outcome in the place of the one of its seed and target
     *
     * @param string|null $cursor where a batched seed goes on;
     *                            null where it took no step yet,
     *                            and once nothing is left
     *
     * @throws DatabaseException
     */
    public function change(
        JobId $jobId,
        Outcome $outcome,
        ?string $cursor,
    ): void;

    /**
     * @return array<string, Outcome> those of the job on the target,
     *                                by the label of the seed
     *
     * @throws DatabaseException
     */
    public function at(JobId $jobId, Target $target): array;

    /**
     * the cursor kept with the outcome of the seed, byte for byte as given,
     * null where none is
     *
     * @throws DatabaseException
     */
    public function cursor(
        JobId $jobId,
        SeedId $seedId,
        Target $target,
    ): ?string;

    /**
     * the outcomes of a job a query of their fields (`OutcomeFields`) keeps,
     * the id ending every sort
     *
     * @return Page<KeptOutcome> and how many the filter keeps
     *                           where they were asked to be counted
     *
     * @throws DatabaseException
     */
    public function page(JobId $jobId, Query $query): Page;
}
