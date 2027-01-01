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
 * a migration undone step by step, where undoing it takes too long
 * for one request. a `Migration` and a `Batched` one may each implement it,
 * in place of `Reversible`, never beside it.
 *
 * a rollback calls `stepDown()` with null first,
 * then with the cursor the previous step returned,
 * until a step returns null. the cursor is stored after every step,
 * as that of `Batched::step()` is and up to the same length
 * (`Batched::MAXIMUM_CURSOR_BYTES`), so a rollback that hits its time limit
 * or dies goes on from the last stored cursor
 * once the migrate run is rolled back again. a step must be safe to repeat:
 * its writes and the stored cursor never share a transaction.
 *
 * a step that throws, or a cursor too long, fails the migration,
 * and the next rollback of the migrate run goes on from the last stored cursor.
 * a migrate run that comes first applies the migration again from its start,
 * on top of what the steps left: a cursor of `stepDown()` tells nothing
 * of where `step()` would go on
 *
 * @api
 */
interface BatchedReversible
{
    /**
     * undoes one step of the change on the target the context tells of
     *
     * @param string|null $cursor null on the first step
     *
     * @return string|null where the next step starts,
     *                     null once the change is undone
     */
    public function stepDown(Context $context, ?string $cursor): ?string;
}
