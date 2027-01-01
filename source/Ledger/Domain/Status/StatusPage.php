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

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;

/**
 * where the migrations of a window stand,
 * and, whatever the filter and the window, every refusal
 * and what a migrate run would apply
 *
 * @internal
 */
final readonly class StatusPage
{
    /**
     * @param Page<RegisteredMigration> $migrations
     * @param list<Refusal> $refusals as `Status::$refusals` tells them
     * @param list<RegisteredMigration> $planned as `Status::plannedEntries()`
     *                                           gives them
     */
    public function __construct(
        public Page $migrations,
        public array $refusals,
        public array $planned,
    ) {}
}
