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

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\LockHolders;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;

/**
 * who holds the lock of the network where a run of the ledger holds it:
 * the run the history keeps as running in another process,
 * told with the reason the lock gave. a run of another network
 * is never told of
 */
final readonly class RunLockHolders implements LockHolders
{
    /**
     * another process holds the lock for a run the history knows:
     * `waitSeconds` as the lock told it, the `run` by its id, its `kind`,
     * its `job`, the `entryPoint` and the `user`, 0 for none,
     * it was asked from, and its `startTime`, a unix timestamp
     */
    public const string HELD_BY_RUN = Area::NAMESPACE_NAME
        . '/lock held by a migration run';

    public function __construct(
        private RunReader $runs,
    ) {}

    #[Override]
    public function holderOf(Reason $held): ?Reason
    {
        $run = LockHeldException::HELD === $held->code
            ? $this->runs->holdingTheLock()
            : null;

        if (null === $run) {
            return null;
        }

        return new Reason(self::HELD_BY_RUN, [
            'waitSeconds' => $held->number('waitSeconds'),
            'run'         => $run->id->value,
            'kind'        => $run->kind->value,
            'job'         => $run->jobId->value,
            'entryPoint'  => $run->origin->entryPoint->value,
            'user'        => $run->origin->userId,
            'startTime'   => $run->startTime->getTimestamp(),
        ]);
    }
}
