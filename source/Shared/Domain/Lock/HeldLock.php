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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Lock;

use Closure;
use LogicException;

/**
 * a lock this process took (`Lock::take()`), held until the work it was taken
 * for ends or lets it go
 *
 * @internal
 */
final class HeldLock
{
    private bool $isHeld = true;

    /**
     * @param Closure(): void $release lets go of the lock, called once
     */
    public function __construct(private readonly Closure $release) {}

    /**
     * runs the work and lets go of the lock, whichever way the work ends
     *
     * @template T
     *
     * @param callable(Closure(): void): T $work given what lets go of the lock
     *                                           before the work ends
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws LogicException when the lock was let go already,
     *                        as the work would run beside that of others
     */
    public function run(callable $work): mixed
    {
        if (! $this->isHeld) {
            throw new LogicException(
                'the lock was let go: take it again for further work',
            );
        }

        try {
            return $work($this->release(...));
        } finally {
            $this->release();
        }
    }

    private function release(): void
    {
        if (! $this->isHeld) {
            return;
        }

        $this->isHeld = false;

        ($this->release)();
    }
}
