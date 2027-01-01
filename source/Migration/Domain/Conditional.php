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

namespace Polunich\Mihratsiia\Core\Migration\Domain;

/**
 * a migration that applies to a target only while a condition holds:
 * until it does, a migrate run skips the migration and the next one asks again.
 * a skipped migration is not outstanding: the status and the checks
 * of the site ask the condition as well, until the migration is applied.
 * a `Batched` one is not asked again once its first step ended:
 * paused or stopped by a failure, it goes on from its cursor,
 * whatever its steps made of the condition
 *
 * @api
 */
interface Conditional
{
    /**
     * whether the migration applies to the target the context tells of,
     * as the target stands now.
     * every run, check and read of the status asks it,
     * so it must change nothing and answer fast.
     * where it throws, the migration counts as outstanding,
     * and the migrate run that asks it records the migration failed
     */
    public function isApplicable(Context $context): bool;
}
