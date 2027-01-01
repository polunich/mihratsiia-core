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

use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunHistory;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Attempt;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\RemovalsOnTarget;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * records what became on a target of the migrations
 * an extension declares removed (`RemovalsOnTarget`): it marks the rows
 * of those applied there deleted, and adds a row for each that the target
 * never had. all are kept with their outcomes or none,
 * so a run that dies leaves the target as it was
 *
 * @internal
 */
final readonly class RecordRemovals
{
    public function __construct(
        private Entries $entries,
        private RunHistory $history,
        private ClockInterface $clock,
    ) {}

    /**
     * @param array<string, Entry> $rows the extension's rows
     *                                   on the target, by migration
     *
     * @throws DatabaseException
     */
    public function __invoke(
        Extension $extension,
        Target $target,
        array $rows,
        MigrateReportBuilder $builder,
    ): void {
        $removals = RemovalsOnTarget::of($extension, $target, $rows);

        if (! $removals->isUnrecorded()) {
            return;
        }

        $attempt  = new Attempt($builder->runId, $this->clock->now());
        $changed  = [];
        $outcomes = [];

        foreach ($removals->appliedRows as $row) {
            $changed[]  = $row->deleted();
            $outcomes[] = self::removal($row->id, Result::Deleted);
        }

        foreach ($removals->replacedIds as $id) {
            $changed[]  = Entry::replaced($id, $attempt);
            $outcomes[] = self::removal($id, Result::Replaced);
        }

        $this->history->keepAll(
            $builder->runId,
            $outcomes,
            fn() => $this->saveEach($changed),
        );

        foreach ($outcomes as $outcome) {
            $builder->add($outcome);
        }
    }

    /**
     * the outcome of a removed migration, of which nothing ran
     */
    private static function removal(EntryId $id, Result $result): Outcome
    {
        return new Outcome($id->migrationId, $id->target, $result, 0);
    }

    /**
     * @param list<Entry> $rows
     *
     * @throws DatabaseException
     */
    private function saveEach(array $rows): void
    {
        foreach ($rows as $row) {
            $this->entries->save($row);
        }
    }
}
