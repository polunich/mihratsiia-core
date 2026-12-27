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

/**
 * a record of a list that names its records by nothing of their own: its place
 * in the order of the list, from 1, which the interfaces name it by
 *
 * @internal
 *
 * @template-covariant T
 */
final readonly class NumberedRecord
{
    /**
     * @param T $record
     */
    public function __construct(
        public int $number,
        public mixed $record,
    ) {}

    /**
     * the one field a numbered record is sorted by
     */
    public static function id(): Field
    {
        return new Field('id', FieldKind::Number, []);
    }

    /**
     * the fields of a query of numbered records: the id alone
     */
    public static function fields(): Fields
    {
        return new Fields(self::id());
    }

    /**
     * what reads a record, reading it in its numbered form
     *
     * @template I
     * @template R
     *
     * @param Closure(I): R $read
     *
     * @return Closure(self<I>): R
     */
    public static function reading(Closure $read): Closure
    {
        return static fn(self $numbered): mixed => $read($numbered->record);
    }

    /**
     * a list whose queries sort and read on by the numbers alone
     *
     * @template R
     *
     * @param list<R> $records
     *
     * @return QueryableList<self<R>>
     */
    public static function listOf(array $records): QueryableList
    {
        return new QueryableList(
            array_map(
                static fn(int $index, mixed $record): self
                    => new self($index + 1, $record),
                array_keys($records),
                $records,
            ),
            static fn(self $numbered): int => $numbered->number,
        );
    }
}
