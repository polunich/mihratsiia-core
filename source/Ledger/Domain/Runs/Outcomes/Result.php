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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes;

/**
 * what one migration on one target came to in a run. a minor version may add
 * a case, so code outside that matches on one keeps a `default` arm
 *
 * @api
 */
enum Result: string
{
    case Applied    = 'applied';
    case Skipped    = 'skipped';
    case Paused     = 'paused';
    case Failed     = 'failed';
    case RolledBack = 'rolled back';

    /**
     * a repair made the stored checksum match the edited file,
     * on every target that applied it
     */
    case Realigned = 'realigned';

    /**
     * a migration whose file is gone was marked deleted: by a repair,
     * or by a migrate run where its extension declared it removed
     */
    case Deleted = 'deleted';

    /**
     * a migrate run recorded a migration its extension declared removed
     * on a target that has nothing of the extension yet
     */
    case Replaced = 'replaced';

    /**
     * the rows of a migration were dropped: by a forget on every target,
     * as of an extension id no code keeps, or by a repair on a site
     * or a network that no longer exists
     */
    case Forgotten = 'forgotten';
}
