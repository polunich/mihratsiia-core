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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status;

/**
 * a status in counts (`Status::counts()`): the migrations a migrate run
 * would apply, the failed ones among them, the applied ones a migrate run
 * refuses their extension over, and the extensions and migrations refused
 *
 * @internal
 */
final readonly class StatusCounts
{
    public function __construct(
        public int $outstandingCount,
        public int $failedCount,
        public int $invalidCount,
        public int $refusalCount,
    ) {}
}
