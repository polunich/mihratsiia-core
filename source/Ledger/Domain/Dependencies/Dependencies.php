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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

/**
 * what the migrations of the ledger need of one another, on each target
 * as a run last took it from the code: it tells a rollback of the migrations
 * of an extension whose code no process loads any more.
 * those of a row of the ledger go with that row.
 * a row relies on what it needs while something of the migration
 * is left on the target (`Entry::reliesOnOthers()`).
 * a writer holds the lock, as one of the ledger does
 */
interface Dependencies
{
    /**
     * those of the rows of the extensions on the target
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<RecordedDependency> in no order
     *
     * @throws DatabaseException
     */
    public function at(Target $target, array $extensionIds): array;

    /**
     * keeps the given ones of the extensions on the target,
     * in place of those kept before
     *
     * @param list<ExtensionId> $extensionIds
     * @param list<RecordedDependency> $dependencies each of a row
     *                                               the ledger holds
     *                                               on the target,
     *                                               of one of the extensions
     *
     * @throws DatabaseException
     */
    public function replace(
        Target $target,
        array $extensionIds,
        array $dependencies,
    ): void;

    /**
     * drops those of the row, whose migration was undone
     *
     * @throws DatabaseException
     */
    public function removeOf(EntryId $dependentId): void;

    /**
     * the migrations that rely on one of the extension,
     * on the target and on those below it: of each pair the row
     * begun last, but none that the run, or a run of the job, applied
     *
     * @return list<RecordedDependency> by the migration that relies on another,
     *                                  then by the needed one
     *
     * @throws DatabaseException
     */
    public function relyingOn(
        ExtensionId $needed,
        Target $target,
        RunId|JobId $except,
    ): array;
}
