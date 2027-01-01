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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * reads the rows a rollback of a migrate run undoes: those of the versioned
 * migrations it applied that are applied still, on the targets of a selection,
 * a site that moved to another network since among them, which refuses
 * the rollback.
 * a run the history of the network does not hold has none
 *
 * @internal
 */
final readonly class ReadUndoneEntries
{
    public function __construct(
        private Entries $entries,
        private Runs $runs,
    ) {}

    /**
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    public function __invoke(RunId $runId, Selection $selection): array
    {
        if (null === $this->runs->find($runId)) {
            return [];
        }

        $versioned = array_filter(
            $this->entries->appliedBy($runId),
            self::isVersioned(...),
        );

        return array_values(array_filter(
            $versioned,
            static fn(Entry $entry): bool
                => $selection->includesTarget($entry->id->target),
        ));
    }

    private static function isVersioned(Entry $entry): bool
    {
        $category = MigrationCategory::fromName(
            $entry->id->migrationId->migrationName,
        );

        return MigrationCategory::Versioned === $category;
    }
}
