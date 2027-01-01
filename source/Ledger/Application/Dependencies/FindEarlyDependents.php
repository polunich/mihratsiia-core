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

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;

/**
 * finds the migrations of other extensions that an extension asks to wait
 * for one of its own (`Extension::withDependents()`), and that were applied
 * before it: a run can tell of them, but not hold them back
 *
 * @internal
 */
final readonly class FindEarlyDependents
{
    public function __construct(
        private Entries $entries,
    ) {}

    /**
     * finds none for a repeatable migration that was applied before:
     * its row keeps its last application, not its first
     *
     * @param Extension $extension of the migration
     * @param EntryId $id the migration on its target
     * @param Entry|null $row its row there, null for none
     *
     * @return list<MigrationId> those applied on the target, or on one below it
     *
     * @throws DatabaseException
     */
    public function __invoke(
        Extension $extension,
        EntryId $id,
        ?Entry $row,
    ): array {
        $name     = $id->migrationId->migrationName;
        $category = MigrationCategory::fromName($name);
        $early    = [];

        if (
            MigrationCategory::Repeatable === $category
            && true === $row?->state->isApplied()
        ) {
            return [];
        }

        foreach ($extension->declarations->dependents->of($name) as $dependent) {
            $first = $this->entries->firstRelying($dependent, $id->target);

            if (null !== $first && true !== $row?->precedes($first)) {
                $early[] = $dependent;
            }
        }

        return $early;
    }
}
