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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Query;

use Closure;
use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Direction;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;

/**
 * records held in memory whole, which a query reads as it reads a table:
 * by the same filter, sort and window. records the sort leaves equal stay
 * in the order of the list, so the order is total without an id
 *
 * @template T of object
 */
final readonly class QueryableList
{
    /**
     * `$valueOf` gives the value of a field in a record,
     * null where it has none
     *
     * @param list<T> $records
     * @param Closure(
     *     T,
     *     Field,
     * ): (int|string|bool|DateTimeImmutable|null) $valueOf
     */
    public function __construct(
        private array $records,
        private Closure $valueOf,
    ) {}

    /**
     * @return Page<T> the records of the window, and how many the filter keeps
     *                 where they were asked to be counted
     */
    public function find(Query $query): Page
    {
        $kept = $this->matching($query->filter);

        usort(
            $kept,
            fn(object $left, object $right): int
                => $this->compare($query->order, $left, $right),
        );

        $window = $query->window;
        $items  = array_slice($kept, $window->offset, $window->limit);

        return new Page(
            $items,
            $query->isTotalCountRequested ? count($kept) : null,
            isLast: $window->offset + count($items) >= count($kept),
        );
    }

    /**
     * @return list<T> the records the filter keeps, all of them without one,
     *                 in the order of the list
     */
    public function matching(?Filter $filter): array
    {
        if (null === $filter) {
            return $this->records;
        }

        return array_values(array_filter(
            $this->records,
            fn(object $record): bool => $this->accepts($filter, $record),
        ));
    }

    /**
     * @param T $record
     */
    private function accepts(Filter $filter, object $record): bool
    {
        return $filter->accept(new FilterEvaluator(
            fn(Field $field): int|string|bool|DateTimeImmutable|null
                => ($this->valueOf)($record, $field),
        ));
    }

    /**
     * @param list<Order> $order
     * @param T $left
     * @param T $right
     */
    private function compare(array $order, object $left, object $right): int
    {
        foreach ($order as $part) {
            $compared = $part->field->compare(
                ($this->valueOf)($left, $part->field),
                ($this->valueOf)($right, $part->field),
            );

            if (0 !== $compared) {
                return Direction::Descending === $part->direction
                    ? -$compared
                    : $compared;
            }
        }

        return 0;
    }
}
