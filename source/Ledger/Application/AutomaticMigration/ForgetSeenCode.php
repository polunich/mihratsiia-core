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

namespace Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration;

use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\SeenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;

/**
 * has the next request see to the code of the site once more
 * after a run finished there: it may have applied or repaired
 * what an automatic migration waits for.
 * a run by which the site saw to its code (`MigrateUnseenCode`)
 * leaves the code seen, or each request would make that run again
 *
 * @internal
 */
final readonly class ForgetSeenCode
{
    public function __construct(
        private Runs $runs,
        private SeenCode $seenCode,
    ) {}

    /**
     * @throws DatabaseException
     */
    public function __invoke(RunId $runId): void
    {
        $origin = $this->runs->find($runId)?->origin;

        if (Trigger::PageLoad !== $origin?->trigger) {
            $this->seenCode->forget();
        }
    }
}
