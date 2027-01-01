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
 * a migration that can be undone in one call; one whose undoing takes
 * too long for that is `BatchedReversible`.
 * a rollback refuses to start
 * unless every migration of the migrate run it undoes is one or the other,
 * so no migrate run is left half undone for want of a `down()`
 *
 * `down()` must be safe to run again: mysql commits implicitly around DDL,
 * so a rollback that dies after `down()` and before the row of the ledger
 * tells of it leaves the row rolling back, and the next rollback
 * of the migrate run runs `down()` again: a table is dropped where it exists.
 * so does the next rollback after a `down()` that threw,
 * unless a migrate run applied the migration again before it
 *
 * @api
 */
interface Reversible
{
    /**
     * undoes on the target the context tells of what `up()` applied there
     */
    public function down(Context $context): void;
}
