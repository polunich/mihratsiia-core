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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

/**
 * what a run does to the ledger; a read of it is no run
 *
 * @api
 */
enum RunKind: string
{
    case Migrate = 'migrate';

    case Repair = 'repair';

    case RollBack = 'rollback';

    /**
     * records or hands over the owner of one extension id,
     * running no migration
     */
    case HandOver = 'hand-over';

    /**
     * drops the rows and the owner the ledger keeps of one extension id,
     * running no migration
     */
    case Forget = 'forget';

    /**
     * whether a time limit stops a run of the kind before its work is done;
     * one of any other kind runs to its end
     *
     * @internal
     */
    public function hasTimeLimit(): bool
    {
        return self::Migrate === $this || self::RollBack === $this;
    }
}
