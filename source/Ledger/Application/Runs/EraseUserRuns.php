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

/**
 * the history's part of erasing one user's personal data:
 * the runs stay, the audit of what changed the schema, as no one's
 *
 * @internal
 */
final readonly class EraseUserRuns
{
    public function __construct(
        private Runs $runs,
    ) {}

    /**
     * @return int the runs changed
     *
     * @throws DatabaseException
     */
    public function __invoke(int $userId): int
    {
        return 0 === $userId ? 0 : $this->runs->anonymize($userId);
    }

    /**
     * the same in every network, as the account is gone from all of them
     *
     * @return int the runs changed
     *
     * @throws DatabaseException
     */
    public function ofDeletedUser(int $userId): int
    {
        return 0 === $userId
            ? 0
            : $this->runs->anonymizeInEveryNetwork($userId);
    }
}
