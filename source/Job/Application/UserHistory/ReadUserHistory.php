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

namespace Polunich\Mihratsiia\Core\Job\Application\UserHistory;

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;

/**
 * the jobs one user asked for, a window at a time;
 * a module that keeps records of a user of its own reads them itself
 *
 * @internal
 */
final readonly class ReadUserHistory
{
    public function __construct(
        private Jobs $jobs,
    ) {}

    /**
     * @return Page<Job> oldest first
     *
     * @throws DatabaseException
     */
    public function __invoke(int $userId, Window $window): Page
    {
        if (0 === $userId) {
            return new Page([], null, isLast: true);
        }

        return $this->jobs->ofUser($userId, $window);
    }
}
