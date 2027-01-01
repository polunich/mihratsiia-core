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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Skips;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Scope;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the skips of every network of the installation:
 * each migration whose condition did not hold on a target (`Conditional`)
 * as a migrate run last asked it there.
 * they tell a process that does not run the code of an extension
 * what it cannot ask.
 * a skip is no row of the ledger: it says nothing of whether the migration
 * was applied or begun before, which the row beside it keeps saying.
 * a writer holds the lock, as one of the ledger does
 */
interface Skips
{
    /**
     * the skips on one target of the given extensions
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<string, array<string, true>> by extension id,
     *                                            then by migration name
     *
     * @throws DatabaseException
     */
    public function at(Target $target, array $extensionIds): array;

    /**
     * keeps the skip, once however often it is added
     *
     * @throws DatabaseException
     */
    public function add(EntryId $id): void;

    /**
     * @throws DatabaseException
     */
    public function remove(EntryId $id): void;

    /**
     * the networks and the sites the skips of the network name
     * (`Scope::Network`) that are gone, the networks first, each in id order
     *
     * @return list<Target>
     *
     * @throws DatabaseException
     */
    public function goneTargets(): array;

    /**
     * drops every skip of the extension
     *
     * @param non-empty-list<Scope> $scopes
     *
     * @throws DatabaseException
     */
    public function removeExtension(
        ExtensionId $extensionId,
        array $scopes,
    ): void;

    /**
     * drops every skip on the target
     *
     * @throws DatabaseException
     */
    public function removeTarget(Target $target): void;
}
