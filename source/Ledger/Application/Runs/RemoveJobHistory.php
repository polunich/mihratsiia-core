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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Runs;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * the ledger's part of deleting jobs, all or none:
 * their runs, with the outcomes of the runs.
 * the deletion holds the lock of the network,
 * under which every write of the history is made,
 * and asked first why the jobs must stay (`RunDeletionRefusals`),
 * so no row of the ledger names a run removed
 *
 * @internal
 */
final readonly class RemoveJobHistory
{
    public function __construct(private Runs $runs) {}

    /**
     * @param list<JobId> $jobIds
     *
     * @throws DatabaseException
     */
    public function __invoke(array $jobIds): void
    {
        $this->runs->removeOfJobs($jobIds);
    }
}
