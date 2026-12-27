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

namespace Polunich\Mihratsiia\Core\Job\Domain\Deletion;

use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEvent;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * the jobs are deleted, and are about to go with their sites:
 * every module that keeps rows naming a job of them removes those first,
 * so a process stopped in between leaves jobs that a second deletion removes,
 * never a row naming a job removed.
 * it is published under the lock of the network, which the deletion holds,
 * and no module refused the jobs (`DeletionRefusals`).
 * a subscriber fails only as the database fails it: it takes no lock
 */
final readonly class JobsDeleting implements IntegrationEvent
{
    /**
     * @param list<JobId> $jobIds
     */
    public function __construct(
        public array $jobIds,
    ) {}
}
