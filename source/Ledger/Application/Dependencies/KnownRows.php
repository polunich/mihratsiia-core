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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Dependencies;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * the rows of the targets of one migrate run as it found them,
 * those of an extension on a target read once,
 * and what the run did to a migration since
 *
 * @internal
 */
final class KnownRows
{
    /**
     * @var array<
     *     string,
     *     array<array-key, array<string, Entry>>,
     * > by the key of the target, the extension id and the migration name
     */
    private array $rows = [];

    /**
     * @var array<string, StatusEntry> by the key of the row
     *                                 (`EntryId::key()`), what a file came to
     *                                 against its row
     */
    private array $statuses = [];

    /**
     * @var array<string, Result> by the key of the row
     */
    private array $results = [];

    /**
     * @var array<string, true> by the key of the row
     */
    private array $passedOver = [];

    public function __construct(
        private readonly RecordedRows $recorded,
    ) {}

    /**
     * the rows of the extensions on the target,
     * those not read yet by one query
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<string, array<string, Entry>> by the id of each,
     *                                             then by migration name
     *
     * @throws DatabaseException
     */
    public function at(Target $target, array $extensionIds): array
    {
        $key    = $target->key();
        $unread = array_values(array_filter(
            $extensionIds,
            fn(ExtensionId $extensionId): bool
                => ! isset($this->rows[$key][$extensionId->value]),
        ));

        if ([] !== $unread) {
            $read = $this->recorded->at($target, $unread);

            foreach ($unread as $extensionId) {
                $id = $extensionId->value;

                $this->rows[$key][$id] = $read[$id] ?? [];
            }
        }

        $rows = [];

        foreach ($extensionIds as $extensionId) {
            $id        = $extensionId->value;
            $rows[$id] = $this->rows[$key][$id];
        }

        return $rows;
    }

    /**
     * the rows of the extension on the target
     *
     * @return array<string, Entry> by migration name
     *
     * @throws DatabaseException
     */
    public function of(ExtensionId $extensionId, Target $target): array
    {
        return $this->at($target, [$extensionId])[$extensionId->value];
    }

    /**
     * the row of the migration, null for none
     *
     * @throws DatabaseException
     */
    public function row(EntryId $id): ?Entry
    {
        $rows = $this->of($id->migrationId->extensionId, $id->target);

        return $rows[$id->migrationId->migrationName->value] ?? null;
    }

    /**
     * where the migration of the file stood on the target
     * before the run took it, its condition not asked
     *
     * @throws DatabaseException
     */
    public function status(MigrationFile $file, Target $target): StatusEntry
    {
        $id = new EntryId($file->id(), $target);

        return $this->statuses[$id->key()]
            ??= StatusEntry::of($id, $file, $this->row($id));
    }

    /**
     * the migrations of the extension that the run considers on the target
     * (`StatusEntry::isConsidered()`)
     *
     * @return list<MigrationFile> in name order
     *
     * @throws DatabaseException
     */
    public function considered(
        AvailableMigrations $migrations,
        Target $target,
    ): array {
        $considered = [];

        foreach ($migrations->files($target->kind()) as $file) {
            if ($this->status($file, $target)->isConsidered()) {
                $considered[] = $file;
            }
        }

        return $considered;
    }

    /**
     * keeps what the run did to the migration
     */
    public function add(EntryId $id, Result $result): void
    {
        $this->results[$id->key()] = $result;
    }

    /**
     * keeps that the run passes over the migration, which an operator applies
     */
    public function passOver(EntryId $id): void
    {
        $this->passedOver[$id->key()] = true;
    }

    public function isPassedOver(EntryId $id): bool
    {
        return isset($this->passedOver[$id->key()]);
    }

    /**
     * what the run did to the migration, null where it did not reach it
     */
    public function result(EntryId $id): ?Result
    {
        return $this->results[$id->key()] ?? null;
    }
}
