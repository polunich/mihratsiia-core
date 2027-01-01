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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Baselines;

/**
 * what an extension applied with a runner of its own before it came here,
 * so that none of it runs again.
 * read each time it is needed
 * until the extension has a record of its own here, and never after
 *
 * @api
 */
interface Baseline
{
    /**
     * every migration the old runner applied, on each target it applied it on.
     * it is asked for all of them each time: by every status, check
     * and migrate run of a site, until the first migrate run of the network
     * records them. so reading and holding all of them has to fit
     * into one request; where the runner kept a table, a `HistoryTable`
     * in place of this code is read for one site at a time
     *
     * @return iterable<BaselineEntry> an entry of a site that no longer exists
     *                                 is passed over
     */
    public function entries(): iterable;
}
