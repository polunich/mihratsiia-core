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

use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * why jobs must stay, as a module that keeps rows naming them knows:
 * what those rows tell would lose its sense once the jobs go
 */
interface DeletionRefusals
{
    /**
     * asked under the lock of the network, which the deletion holds
     * until the jobs go, so what a module reads here stays as it is
     *
     * @param non-empty-list<JobId> $jobIds the jobs deleted together:
     *                                      what one of them names
     *                                      of another keeps neither
     *
     * @return list<Reason> why each job of them that must stay stays,
     *                      each naming its job by `job`;
     *                      none where every one of them may go
     *
     * @throws DatabaseException
     */
    public function of(array $jobIds): array;
}
