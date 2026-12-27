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

use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * keeps the jobs of one user as no one's:
 * they stay, the audit of what was asked,
 * and lose the user id and the application password's UUID;
 * a module that keeps records of the user erases its own
 *
 * @internal
 */
final readonly class EraseUserHistory
{
    public function __construct(
        private Jobs $jobs,
    ) {}

    /**
     * @return int the jobs changed
     *
     * @throws DatabaseException
     */
    public function __invoke(int $userId): int
    {
        if (0 === $userId) {
            return 0;
        }

        return $this->jobs->anonymize($userId);
    }

    /**
     * the same in every network, as the account is gone from all of them
     *
     * @return int the jobs changed
     *
     * @throws DatabaseException
     */
    public function ofDeletedUser(int $userId): int
    {
        if (0 === $userId) {
            return 0;
        }

        return $this->jobs->anonymizeInEveryNetwork($userId);
    }
}
