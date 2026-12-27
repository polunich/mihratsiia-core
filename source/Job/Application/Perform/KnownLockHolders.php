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

namespace Polunich\Mihratsiia\Core\Job\Application\Perform;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\LockHolders;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * the holders of the lock of the network
 * as every module that takes it knows them, asked in the order they were added:
 * the first that names the holder tells it
 *
 * @internal
 */
final class KnownLockHolders implements LockHolders
{
    /**
     * @var list<LockHolders>
     */
    private array $holders = [];

    public function add(LockHolders $holders): void
    {
        $this->holders[] = $holders;
    }

    #[Override]
    public function holderOf(Reason $held): ?Reason
    {
        foreach ($this->holders as $holders) {
            $holder = $holders->holderOf($held);

            if (null !== $holder) {
                return $holder;
            }
        }

        return null;
    }
}
