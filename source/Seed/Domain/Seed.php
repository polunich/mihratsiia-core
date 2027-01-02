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
 * fills the tables of a target with data for development,
 * a demonstration or a test. a seed file returns an instance:
 * `return new class () implements Seed { ... };`
 *
 * data that every site needs is no seed: a repeatable migration writes it,
 * since no migrate run takes a seed, that of a new site included.
 *
 * a seed runs whole each time it is asked for, whatever ran before,
 * and one that died midway runs again, so `run()` must be safe to repeat:
 * it looks for a row before it adds it, or empties what it fills.
 *
 * a seed fails by throwing, or by a query it sends through `$wpdb` that fails:
 * from that query on, no query that may change data runs,
 * and the seed fails once the call returns.
 * a query that may fail runs under `$wpdb->suppress_errors()`
 *
 * HTML is stored as the seed gives it, whoever started the job:
 * wordpress filters none of it by what a user may store
 *
 * @api
 */
interface Seed
{
    /**
     * fills the tables of the target the context tells of
     */
    public function run(Context $context): void;
}
