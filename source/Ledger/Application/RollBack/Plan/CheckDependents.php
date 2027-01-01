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

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\Dependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\Dependency;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\DependencyGraph;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;

/**
 * tells which migrations a rollback cannot undo, since one that stays applied
 * needs them, on their target or on one below it.
 *
 * an extension the process has the code of tells what its migrations need
 * itself, so a dependency added or taken away counts at once;
 * for any other the record tells it (`Dependencies`).
 * a needed migration that its extension removed, and that was never applied
 * there, was met by what the extension had there then:
 * none of that can be undone either.
 * a repeatable migration keeps nothing from being undone:
 * no rollback undoes it, so nothing would ever free what it needs
 *
 * @internal
 */
final readonly class CheckDependents
{
    /**
     * a migration that one applied by another run needs: `dependent`,
     * that one, `target`, where it is applied, and `run`,
     * the migrate run that applied it
     */
    public const string NEEDED = Area::NAMESPACE_NAME . '/migration needed';

    /**
     * a migration that one recorded as a baseline needs, which no rollback
     * undoes: `dependent` and `target`
     */
    public const string NEEDED_BY_BASELINE = Area::NAMESPACE_NAME
        . '/migration needed by a baseline';

    /**
     * a migration that one stopped between its steps needs
     * to go on: `dependent` and `target`
     */
    public const string NEEDED_BY_UNFINISHED = Area::NAMESPACE_NAME
        . '/migration needed by an unfinished one';

    public function __construct(
        private Entries $entries,
        private Dependencies $dependencies,
        private Networks $networks,
    ) {}

    /**
     * @param RunId|JobId $applying the run, or the whole job, whose every row
     *                              counts as undone
     * @param list<Entry> $undone the rows the rollback undoes,
     *                            those of one run
     * @param list<Extension> $extensions those the process registers
     *
     * @return list<Refusal> one for each migration that stays applied
     *                       and each that it needs
     *
     * @throws DatabaseException
     */
    public function __invoke(
        RunId|JobId $applying,
        array $undone,
        array $extensions,
    ): array {
        $graph    = self::graph($extensions);
        $rows     = new KnownRows(new RecordedRows($this->entries));
        $refusals = [];

        foreach (self::byTarget($undone) as $undoneThere) {
            $reliances = $this->reliances(
                $undoneThere[0]->id,
                $applying,
                $graph,
                $extensions,
                $rows,
            );

            foreach ($reliances as [$dependency, $dependent]) {
                $relied = $this->relied(
                    $undoneThere,
                    $dependency,
                    $dependent,
                    $rows,
                );

                foreach ($relied as $row) {
                    $key = $row->id->key() . ' ' . $dependent->id->key();

                    $refusals[$key] = Refusal::ofMigration(
                        $row->id->migrationId,
                        self::reason($dependent),
                    );
                }
            }
        }

        return array_values($refusals);
    }

    /**
     * @param list<Extension> $extensions
     */
    private static function graph(array $extensions): DependencyGraph
    {
        return DependencyGraph::of(array_map(
            static fn(Extension $extension): array
                => [$extension->id, $extension->declarations],
            $extensions,
        ));
    }

    /**
     * the rows by extension and target
     *
     * @param list<Entry> $rows
     *
     * @return array<string, non-empty-list<Entry>>
     */
    private static function byTarget(array $rows): array
    {
        $byTarget = [];

        foreach ($rows as $row) {
            $key = $row->id->target->key() . ' '
                . $row->id->migrationId->extensionId->value;

            $byTarget[$key][] = $row;
        }

        return $byTarget;
    }

    /**
     * the dependencies on the migrations of the extension, each with a row
     * that relies on it on the target or below it, which the run,
     * or the job, did not apply:
     * those the code of the process tells, and those recorded
     * of the extensions it has no code of
     *
     * @param EntryId $undone a row of the extension on the target
     * @param list<Extension> $extensions those the process registers
     *
     * @return list<array{Dependency, Entry}>
     *
     * @throws DatabaseException
     */
    private function reliances(
        EntryId $undone,
        RunId|JobId $applying,
        DependencyGraph $graph,
        array $extensions,
        KnownRows $rows,
    ): array {
        $needed    = $undone->migrationId->extensionId;
        $target    = $undone->target;
        $reliances = [];

        foreach ($graph->dependenciesOn($needed) as $dependency) {
            $dependent = $dependency->dependent;

            if (! self::isUndoable($dependent)) {
                continue;
            }

            $row = $this->entries->lastRelying($dependent, $target, $applying);

            if (null !== $row) {
                $reliances[] = [$dependency, $row];
            }
        }

        $recorded = $this->dependencies->relyingOn(
            $needed,
            $target,
            $applying,
        );

        foreach ($recorded as $one) {
            $row = $rows->row($one->dependent);

            if (null !== $row && ! self::isOfAny($row->id, $extensions)) {
                $dependency = new Dependency(
                    $row->id->migrationId,
                    $one->needed,
                    isRequired: true,
                );
                $reliances[] = [$dependency, $row];
            }
        }

        return $reliances;
    }

    /**
     * @param list<Extension> $extensions
     */
    private static function isOfAny(EntryId $id, array $extensions): bool
    {
        return array_any(
            $extensions,
            static fn(Extension $extension): bool
                => $extension->id->equals($id->migrationId->extensionId),
        );
    }

    private static function isUndoable(MigrationId $migrationId): bool
    {
        $category = MigrationCategory::fromName($migrationId->migrationName);

        return MigrationCategory::Versioned === $category;
    }

    /**
     * those of the rows that the dependent migration relies on.
     * one it was only asked to wait for (`Extension::withDependents()`)
     * counts where it was applied first
     *
     * @param non-empty-list<Entry> $undone of the extension of the needed one,
     *                                      on one target
     *
     * @return list<Entry>
     *
     * @throws DatabaseException
     */
    private function relied(
        array $undone,
        Dependency $dependency,
        Entry $dependent,
        KnownRows $rows,
    ): array {
        $needed = array_find(
            $undone,
            static fn(Entry $row): bool
                => $row->id->migrationId->equals($dependency->needed),
        );

        if (null !== $needed) {
            return $dependency->isRequired || $needed->precedes($dependent)
                ? [$needed]
                : [];
        }

        if (! $this->wasStoodInFor($dependency->needed, $dependent, $rows)) {
            return [];
        }

        return array_values(array_filter(
            $undone,
            static fn(Entry $row): bool => $row->precedes($dependent),
        ));
    }

    /**
     * whether what its extension had there stood in for the needed migration:
     * that one was removed, and never applied there or undone since,
     * so the dependent one could use nothing of it
     *
     * @throws DatabaseException
     */
    private function wasStoodInFor(
        MigrationId $needed,
        Entry $dependent,
        KnownRows $rows,
    ): bool {
        $target = $dependent->id->target;

        foreach ($target->fromAbove($this->networks->servedId()) as $place) {
            $row = $rows->row(new EntryId($needed, $place));

            if (! self::isStoodInFor($row)) {
                return false;
            }
        }

        return $this->entries->isRemoved($needed);
    }

    private static function isStoodInFor(?Entry $needed): bool
    {
        return null === $needed
            || State::Replaced === $needed->state
            || State::RolledBack === $needed->state;
    }

    private static function reason(Entry $dependent): Reason
    {
        $parameters = [
            'dependent' => $dependent->id->migrationId->label(),
            'target'    => $dependent->id->target->label(),
        ];

        if (null !== $dependent->applyingCursor()) {
            return new Reason(self::NEEDED_BY_UNFINISHED, $parameters);
        }

        if (null === $dependent->applyingRunId) {
            return new Reason(self::NEEDED_BY_BASELINE, $parameters);
        }

        return new Reason(
            self::NEEDED,
            [...$parameters, 'run' => $dependent->applyingRunId->value],
        );
    }
}
