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

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * which records a query keeps: a tree of conditions joined by all,
 * any and not, walked by a visitor. a condition is true or false,
 * never unknown: one on a field a record has no value for is false,
 * as a site never checked has no counts, so `not` turns it true
 *
 * @phpstan-type Operand (
 *     int
 *     | string
 *     | bool
 *     | DateTimeImmutable
 *     | list<int|string|bool|DateTimeImmutable>
 * )
 */
abstract readonly class Filter
{
    /**
     * the operand is of the kind of the field: a number, a moment, text,
     * one of the words of a field of choices, or yes or no.
     * a test of null, the one test of a reason, takes yes or no,
     * and "in" takes a list of values of that kind
     *
     * @param Operand $operand
     *
     * @throws InvalidArgumentException when the operand does not fit
     *                                  the field and the comparison
     */
    public static function where(
        Field $field,
        Comparison $comparison,
        int|string|bool|DateTimeImmutable|array $operand,
    ): Condition {
        return new Condition($field, $comparison, $operand);
    }

    /**
     * the records whose field holds one of the values,
     * null among them keeping the records with none
     *
     * @param list<int|string|bool|DateTimeImmutable|null> $values
     *
     * @throws InvalidArgumentException when a value is none of the field's kind
     */
    public static function oneOf(Field $field, array $values): self
    {
        $held = array_values(array_filter(
            $values,
            static fn(int|string|bool|DateTimeImmutable|null $value): bool
                => null !== $value,
        ));
        $holdsOne = new Condition($field, Comparison::In, $held);

        if (count($held) === count($values)) {
            return $holdsOne;
        }

        return new AnyOf([
            $holdsOne,
            new Condition($field, Comparison::IsNull, true),
        ]);
    }

    public static function allOf(self $first, self ...$rest): AllOf
    {
        return new AllOf([$first, ...array_values($rest)]);
    }

    public static function anyOf(self $first, self ...$rest): AnyOf
    {
        return new AnyOf([$first, ...array_values($rest)]);
    }

    public static function not(self $filter): Not
    {
        return new Not($filter);
    }

    /**
     * @template R
     *
     * @param FilterVisitor<R> $visitor
     *
     * @return R
     */
    abstract public function accept(FilterVisitor $visitor): mixed;
}
