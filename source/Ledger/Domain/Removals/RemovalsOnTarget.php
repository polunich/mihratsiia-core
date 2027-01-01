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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Removals;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;

/**
 * what became on one target of the migrations an extension declares removed
 * (`RemovedMigrations`), from the rows of the extension there:
 * one applied there is to be marked deleted;
 * where the target has nothing of the extension, what the extension ships
 * stands in for each, which is to be recorded as replaced;
 * where it has something, one that is neither applied, marked deleted
 * nor replaced was jumped over.
 * the target has something of the extension once a migration of it is applied,
 * paused or marked deleted: one that failed or is being undone tells nothing,
 * since no run ended it, nor does one that a rollback undid
 *
 * @internal
 */
final readonly class RemovalsOnTarget
{
    /**
     * @param list<Entry> $appliedRows the rows to mark deleted
     * @param list<EntryId> $replacedIds the migrations to record as replaced
     * @param array<string, string> $unappliedVersions the version that removed
     *                                                 each jumped over,
     *                                                 by migration name
     */
    private function __construct(
        public array $appliedRows,
        public array $replacedIds,
        public array $unappliedVersions,
    ) {}

    /**
     * @param array<string, Entry> $rows the rows of the extension
     *                                   on the target, by migration name
     */
    public static function of(
        Extension $extension,
        Target $target,
        array $rows,
    ): self {
        $isInUse   = array_any($rows, self::tellsOfUse(...));
        $applied   = [];
        $replaced  = [];
        $unapplied = [];
        $versions  = $extension->declarations->removed->versions($target->kind());

        foreach ($versions as $name => $version) {
            $row   = $rows[$name] ?? null;
            $state = $row?->state;

            if (State::Deleted === $state || State::Replaced === $state) {
                continue;
            }

            if (null !== $row && $row->state->isApplied()) {
                $applied[] = $row;

                continue;
            }

            if ($isInUse) {
                $unapplied[$name] = $version;

                continue;
            }

            $replaced[] = new EntryId(
                new MigrationId($extension->id, new MigrationName($name)),
                $target,
            );
        }

        return new self($applied, $replaced, $unapplied);
    }

    /**
     * whether the row tells that the target has something of the extension
     */
    private static function tellsOfUse(Entry $row): bool
    {
        return State::Deleted === $row->state
            || $row->state->freezesChecksum();
    }

    /**
     * whether a migrate run has a row to write of them
     */
    public function isUnrecorded(): bool
    {
        return [] !== $this->appliedRows || [] !== $this->replacedIds;
    }
}
