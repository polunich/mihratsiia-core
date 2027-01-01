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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Files;

use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * the seeds the code of one site ships for it and for the targets above it,
 * and what a run would refuse there
 *
 * @api
 */
final readonly class SeedList
{
    /**
     * @param list<SeedFile> $seeds in the order a run takes them
     * @param list<Refusal> $refusals the extensions whose seeds a run
     *                                would not take, and why
     *
     * @internal
     */
    public function __construct(
        public array $seeds,
        public array $refusals,
    ) {}
}
