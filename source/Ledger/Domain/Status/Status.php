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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\QueryableList;

/**
 * where every selected migration stands, and the refusals: the extensions
 * a migrate run would refuse that hold a migration of the selection back,
 * and the sites this process does not serve
 *
 * @internal
 */
final readonly class Status
{
    /**
     * @param list<StatusEntry> $entries
     * @param list<Refusal> $refusals
     * @param list<StatusEntry> $taken the migrations a run would take,
     *                                 to apply or to skip, in its order:
     *                                 those of the entries that nothing
     *                                 holds back, with those of extensions
     *                                 not selected that they wait for
     */
    public function __construct(
        public array $entries,
        public array $refusals,
        public array $taken = [],
    ) {}

    /**
     * the entries a query of their fields (`StatusEntryFields`) keeps,
     * in the order of the status where its sort leaves two of them equal
     *
     * @param Closure(StatusEntry): RegisteredMigration $registered the
     *                                                              migration
     *                                                              with the
     *                                                              site that
     *                                                              registers it
     */
    public function page(Query $query, Closure $registered): StatusPage
    {
        $entries = new QueryableList(
            $this->entries,
            StatusEntryFields::valueOf(...),
        );

        return new StatusPage(
            $entries->find($query)->map($registered),
            $this->refusals,
            array_map($registered, $this->plannedEntries()),
        );
    }

    /**
     * how many entries are outstanding, failed and invalid,
     * and how many extensions and migrations are refused
     */
    public function counts(): StatusCounts
    {
        return new StatusCounts(
            count($this->outstandingEntries()),
            count($this->failedEntries()),
            count($this->invalidEntries()),
            count($this->refusals),
        );
    }

    /**
     * entries a migrate run would apply once nothing refuses
     * their extension (`StatusEntry::isOutstanding()`)
     *
     * @return list<StatusEntry>
     */
    public function outstandingEntries(): array
    {
        return array_values(
            array_filter(
                $this->entries,
                static fn(StatusEntry $entry): bool => $entry->isOutstanding(),
            ),
        );
    }

    /**
     * the migrations a run would apply
     *
     * @return list<StatusEntry> in the order of the run
     */
    public function plannedEntries(): array
    {
        return array_values(
            array_filter(
                $this->taken,
                static fn(StatusEntry $entry): bool => $entry->isOutstanding(),
            ),
        );
    }

    /**
     * outstanding entries that a run leaves behind a refusal
     *
     * @return list<StatusEntry>
     */
    public function heldBackEntries(): array
    {
        $taken = [];

        foreach ($this->taken as $entry) {
            $taken[$entry->id->key()] = true;
        }

        return array_values(
            array_filter(
                $this->outstandingEntries(),
                static fn(StatusEntry $entry): bool
                    => ! isset($taken[$entry->id->key()]),
            ),
        );
    }

    /**
     * entries a migrate run would apply or skip once nothing refuses
     * their extension (`StatusEntry::isConsidered()`)
     *
     * @return list<StatusEntry>
     */
    public function consideredEntries(): array
    {
        return array_values(
            array_filter(
                $this->entries,
                static fn(StatusEntry $entry): bool => $entry->isConsidered(),
            ),
        );
    }

    /**
     * entries whose last run failed, the outstanding ones a migrate run
     * would try again
     *
     * @return list<StatusEntry>
     */
    public function failedEntries(): array
    {
        return array_values(
            array_filter(
                $this->entries,
                static fn(StatusEntry $entry): bool
                    => State::Failed === $entry->state(),
            ),
        );
    }

    /**
     * entries a migrate run would refuse over:
     * applied, then changed, gone or unreadable (`StatusEntry::isInvalid()`)
     *
     * @return list<StatusEntry>
     */
    public function invalidEntries(): array
    {
        return array_values(
            array_filter(
                $this->entries,
                static fn(StatusEntry $entry): bool => $entry->isInvalid(),
            ),
        );
    }
}
