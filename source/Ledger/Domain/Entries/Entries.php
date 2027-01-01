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

use IteratorAggregate;
use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;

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
     * the rows of the migrations a migrate run applied that no rollback
     * undid whole (`Entry::$applyingRunId`), on every target
     *
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    public function appliedBy(RunId $runId): array;

    /**
     * the row of the migration that relies on what it needs
     * (`Entry::reliesOnOthers()`), on the target or on one below it:
     * the one begun last, but none that the run, or a run of the job, applied
     * (`Entry::$applyingRunId`); null where there is none
     *
     * @param RunId|JobId|null $except null to leave none out
     *
     * @throws DatabaseException
     */
    public function lastRelying(
        MigrationId $migrationId,
        Target $target,
        RunId|JobId|null $except,
    ): ?Entry;

    /**
     * the same row, the one begun first and whichever run it is of
     *
     * @throws DatabaseException
     */
    public function firstRelying(
        MigrationId $migrationId,
        Target $target,
    ): ?Entry;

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
     * whether a row of the migration on any target, of any network,
     * tells that the code ships it no more: one marked deleted or replaced
     *
     * @throws DatabaseException
     */
    public function isRemoved(MigrationId $migrationId): bool;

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
     * (`Scope::Network`) that are gone, the networks first, each in id order
     *
     * @return list<Target>
     *
     * @throws DatabaseException
     */
    public function goneTargets(): array;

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
     * adds the row of every entry, all of them or none. none of the rows
     * is there yet: an entry whose row is, and two entries of one id,
     * fail the whole. the entries are walked once each time the writes
     * are tried (`UnitOfWork`), so they come as an array, or as an aggregate
     * that reads them anew for each walk and never holds them together
     *
     * @param list<Entry>|IteratorAggregate<mixed, Entry> $entries
     *
     * @throws LogicException when an entry holds a cursor,
     *                        which `save()` keeps
     * @throws DatabaseException when a row is there already,
     *                           or the writes cannot be kept
     */
    public function addAll(array|IteratorAggregate $entries): void;

    /**
     * rewrites the checksum of every row of the migration that froze one,
     * on the installation, on the network and on its sites
     *
     * @return int how many targets it changed,
     *             those that had the checksum already left out
     *
     * @throws DatabaseException
     */
    public function realign(MigrationId $migrationId, Checksum $checksum): int;

    /**
     * marks every row of the migration that froze a checksum deleted,
     * on the installation, on the network and on its sites
     *
     * @return int how many targets it changed
     *
     * @throws DatabaseException
     */
    public function markDeleted(MigrationId $migrationId): int;

    /**
     * drops every row of the migration, in any state
     *
     * @param non-empty-list<Scope> $scopes
     *
     * @return int how many targets had one
     *
     * @throws DatabaseException
     */
    public function removeMigration(
        MigrationId $migrationId,
        array $scopes,
    ): int;

    /**
     * drops every row of the target
     *
     * @throws DatabaseException
     */
    public function removeTarget(Target $target): void;
}
