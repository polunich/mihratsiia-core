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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Repair;

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;

/**
 * a site or a network that no longer exists, whose rows a repair dropped
 *
 * @api
 */
final readonly class ForgottenTarget
{
    /**
     * @param int $migrationCount how many migrations the ledger held a row of
     */
    public function __construct(
        public Target $target,
        public int $migrationCount,
    ) {}
}
