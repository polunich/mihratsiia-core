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

use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * the outcome of a seed as its job keeps it, under a number of its own
 *
 * @internal
 */
final readonly class KeptOutcome
{
    /**
     * @param int $id grows in the order the seeds began
     */
    public function __construct(
        public int $id,
        public JobId $jobId,
        public Outcome $outcome,
    ) {}
}
