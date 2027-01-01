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

namespace Polunich\Mihratsiia\Core\Seed\Domain;

/**
 * a seed too long for one request, run step by step instead of through `run()`.
 * a seed file returns an instance of this or of `Seed`, never of both.
 *
 * the runner calls `step()` with null first,
 * then with the cursor the previous step returned,
 * until a step returns null. the cursor is stored after every step,
 * byte for byte as returned, so a run that hits its time limit
 * or dies resumes from the last stored cursor. a step must be safe to repeat:
 * its writes and the stored cursor never share a transaction.
 *
 * a cursor is a place in the data, such as the number of rows added.
 * one longer than `Migration\Domain\Batched::MAXIMUM_CURSOR_BYTES`
 * fails the seed
 *
 * @api
 */
interface Batched
{
    /**
     * takes one step of filling the target the context tells of
     *
     * @param string|null $cursor null on the first step
     *
     * @return string|null where the next step starts,
     *                     null once the work is done
     */
    public function step(Context $context, ?string $cursor): ?string;
}
