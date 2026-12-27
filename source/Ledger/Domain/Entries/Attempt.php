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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;

/**
 * one attempt of a run at a migration on a target, as it begins.
 * a row of the ledger takes both from it at once,
 * so it never tells the run of one attempt and the start of another
 *
 * @internal
 */
final readonly class Attempt
{
    /**
     * @param DateTimeImmutable $startTime the moment its duration
     *                                     is measured from
     */
    public function __construct(
        public RunId $runId,
        public DateTimeImmutable $startTime,
    ) {}
}
