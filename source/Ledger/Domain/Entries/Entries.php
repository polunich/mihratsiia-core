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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the ledger: one row per migration and target, of every network
 * of the installation. a writer holds the lock,
 * so a transition read from a row is written back with nothing changed between
 */
interface Entries
{
    /**
     * whether the ledger holds no row at all, as before the first migrate run
     *
     * @throws DatabaseException
     */
    public function isEmpty(): bool;

    /**
     * the rows of one target for the given extensions
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<string, array<string, Entry>> by extension id,
     *                                             then by migration name
     *
     * @throws DatabaseException
     */
    public function at(Target $target, array $extensionIds): array;

    /**
     * the rows a migrate run applied that are applied still or that a rollback
     * cut off left rolling back, on every target
     *
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    public function appliedBy(RunId $runId): array;

    /**
     * a row of each checksum the rows of the extensions froze
     * (`State::freezesChecksum()`), those of every network,
     * the one of the first target: whether a migration is invalid turns
     * on its checksum, not on how many targets froze it. a checksum
     * that matches no file may be one another network froze (`frozenAlike()`)
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<Entry> by extension id, migration name and target
     *
     * @throws DatabaseException
     */
    public function frozenEntries(array $extensionIds): array;

    /**
     * the row that froze the checksum of the given one for its migration
     * on the installation, on the network or on a site of it (`Scope`),
     * that of the first target; null where other networks alone froze it
     *
     * @throws DatabaseException
     */
    public function frozenAlike(Entry $entry): ?Entry;

    /**
     * @throws DatabaseException
     */
    public function hasAnyOf(ExtensionId $extensionId, Scope $scope): bool;

    /**
     * the migrations the rows of the extension name,
     * each once whatever its targets and states, in name order
     *
     * @param non-empty-list<Scope> $scopes
     *
     * @return list<MigrationId>
     *
     * @throws DatabaseException
     */
    public function migrationIdsOf(
        ExtensionId $extensionId,
        array $scopes,
    ): array;

    /**
     * the migrations the rows of the target name, in any state,
     * by extension id and migration name
     *
     * @return list<MigrationId>
     *
     * @throws DatabaseException
     */
    public function migrationIdsAt(Target $target): array;

    /**
     * the networks and the sites the rows of the network name
     * (`Scope::Network`), the networks first, each in id order
     *
     * @return list<Target>
     *
     * @throws DatabaseException
     */
    public function targets(): array;

    /**
     * the highest run a row of any network names, null while none does
     *
     * @throws DatabaseException
     */
    public function highestRunId(): ?RunId;

    /**
     * keeps the row as the entry holds it, in place of the row of its id
     *
     * @throws DatabaseException
     */
    public function save(Entry $entry): void;

    /**
     * keeps every entry as it holds it, in place of the rows of their ids,
     * all of them or none
     *
     * @param list<Entry> $entries
     *
     * @throws DatabaseException
     */
    public function saveAll(array $entries): void;

    /**
     * rewrites the checksum of every row of the migration that froze one,
     * on the installation, on the network and on its sites
     *
     * @throws DatabaseException
     */
    public function realign(MigrationId $migrationId, Checksum $checksum): void;

    /**
     * marks every row of the migration that froze a checksum deleted,
     * on the installation, on the network and on its sites
     *
     * @throws DatabaseException
     */
    public function markDeleted(MigrationId $migrationId): void;

    /**
     * @throws DatabaseException
     */
    public function remove(EntryId $id): void;

    /**
     * drops every row of the migration, in any state
     *
     * @param non-empty-list<Scope> $scopes
     *
     * @throws DatabaseException
     */
    public function removeMigration(
        MigrationId $migrationId,
        array $scopes,
    ): void;

    /**
     * drops every row of the target
     *
     * @throws DatabaseException
     */
    public function removeTarget(Target $target): void;
}
