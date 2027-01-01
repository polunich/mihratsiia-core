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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job;

use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what is left applied of the migrate runs of a job, by run and by where.
 * a process finds what the runs of its own network applied (`Runs`)
 */
interface AppliedParts
{
    /**
     * the parts of a job whose runs a row of the ledger still tells
     * to have applied its migration (`Entry::$applyingRunId`);
     * a repeatable migration counts in none, as no rollback undoes it
     *
     * @param Selection $selection the targets, of every extension
     *
     * @return list<AppliedPart> in the order a rollback takes them:
     *                           the sites by their ids,
     *                           then the targets above them,
     *                           the latest run of each first
     *
     * @throws DatabaseException
     */
    public function of(JobId $jobId, Selection $selection): array;

    /**
     * the same parts, those alone of the runs
     * that a process of the site executed
     *
     * @return list<AppliedPart> in the order of `of()`
     *
     * @throws DatabaseException
     */
    public function executedOn(JobId $jobId, SiteId $siteId): array;
}
