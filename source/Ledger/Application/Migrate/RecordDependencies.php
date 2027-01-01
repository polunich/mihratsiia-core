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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\Dependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\RecordedDependency;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\Dependency;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\DependencyGraph;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;

/**
 * records what the migrations applied on a target need, as the code
 * of the run declares it: a rollback reads the record,
 * since that code may be gone by then.
 * a dependency declared after its migration was applied is recorded too,
 * and guards the needed migration from then on. but where the extension
 * of the needed one declares it (`Extension::withDependents()`),
 * a migration applied before that one did not build on it,
 * and nothing is recorded.
 * a repeatable migration is left out: no rollback undoes it,
 * so what it needs could never be undone either
 *
 * @internal
 */
final readonly class RecordDependencies
{
    public function __construct(
        private Dependencies $dependencies,
        private Networks $networks,
    ) {}

    /**
     * @param list<ExtensionId> $extensionIds those the run goes over
     *                                        on the target
     * @param KnownRows $rows the rows as the run leaves them
     *
     * @throws DatabaseException
     */
    public function __invoke(
        Target $target,
        array $extensionIds,
        DependencyGraph $graph,
        KnownRows $rows,
    ): void {
        $this->dependencies->replace(
            $target,
            $extensionIds,
            $this->told($target, $extensionIds, $graph, $rows),
        );
    }

    /**
     * whether what the code declares differs from what is recorded
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @throws DatabaseException
     */
    public function isOutstanding(
        Target $target,
        array $extensionIds,
        DependencyGraph $graph,
        KnownRows $rows,
    ): bool {
        $told = $this->told($target, $extensionIds, $graph, $rows);
        $kept = $this->dependencies->at($target, $extensionIds);

        return self::keys($told) !== self::keys($kept);
    }

    /**
     * @param list<RecordedDependency> $dependencies
     *
     * @return list<string> each once, sorted
     */
    private static function keys(array $dependencies): array
    {
        $keys = [];

        foreach ($dependencies as $dependency) {
            $keys[$dependency->key()] = true;
        }

        ksort($keys, SORT_STRING);

        return array_keys($keys);
    }

    /**
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<RecordedDependency>
     *
     * @throws DatabaseException
     */
    private function told(
        Target $target,
        array $extensionIds,
        DependencyGraph $graph,
        KnownRows $rows,
    ): array {
        // the rows of an extension that waits for nothing are not read
        $waiting = array_values(
            array_filter($extensionIds, $graph->hasDependentOf(...)),
        );
        $told = [];

        foreach ($rows->at($target, $waiting) as $rowsOfExtension) {
            foreach ($rowsOfExtension as $row) {
                array_push($told, ...$this->toldOf($row, $graph, $rows));
            }
        }

        return $told;
    }

    /**
     * what the migration of the row relies on
     *
     * @return list<RecordedDependency>
     *
     * @throws DatabaseException
     */
    private function toldOf(
        Entry $row,
        DependencyGraph $graph,
        KnownRows $rows,
    ): array {
        $told        = [];
        $migrationId = $row->id->migrationId;
        $category    = MigrationCategory::fromName($migrationId->migrationName);

        if (
            MigrationCategory::Versioned !== $category
            || ! $row->reliesOnOthers()
        ) {
            return [];
        }

        foreach ($graph->dependenciesOf($migrationId) as $dependency) {
            if (
                $dependency->isRequired
                || $this->precedes($dependency, $row, $rows)
            ) {
                $told[] = new RecordedDependency($row->id, $dependency->needed);
            }
        }

        return $told;
    }

    /**
     * whether the needed migration was applied before that of the row began,
     * on its target or on one above it
     *
     * @throws DatabaseException
     */
    private function precedes(
        Dependency $dependency,
        Entry $row,
        KnownRows $rows,
    ): bool {
        $places = $row->id->target->fromAbove($this->networks->servedId());

        foreach ($places as $place) {
            $needed = $rows->row(new EntryId($dependency->needed, $place));

            if (true === $needed?->precedes($row)) {
                return true;
            }
        }

        return false;
    }
}
