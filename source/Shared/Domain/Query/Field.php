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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Shared\Domain\Query;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * a field of a record a query filters and sorts on, by its name:
 * the record's own, or one of a record it points at,
 * named by the path to it, the relationship and the field of what it points at
 */
final readonly class Field
{
    /**
     * the segments of a name, each a word in camel case, joined by dots
     */
    private const string NAME = '/^[a-z][A-Za-z0-9]*(\.[a-z][A-Za-z0-9]*)*$/';

    /**
     * @param list<Comparison> $comparisons the comparisons a client may make
     *                                      on the field, each once; none
     *                                      for a field a client only sorts on
     * @param list<string> $choices the words the field holds one of, each once,
     *                              for a field of choices alone
     * @param bool $opensSort whether a client may sort on it,
     *                        where its kind has an order; false
     *                        for a field a client only filters on
     *
     * @throws InvalidArgumentException when the name is no path of words,
     *                                  a comparison or a choice is given twice,
     *                                  or choices are given for another kind
     *                                  or missing for a field of them
     */
    public function __construct(
        public string $name,
        public FieldKind $kind,
        public array $comparisons,
        public array $choices = [],
        private bool $opensSort = true,
    ) {
        if (1 !== preg_match(self::NAME, $name)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a field is named by words in camel case joined by dots, "%s" given',
                    $name,
                ),
            );
        }

        $opened = array_map(
            static fn(Comparison $comparison): string => $comparison->value,
            $comparisons,
        );

        if (array_unique($opened) !== $opened) {
            throw new InvalidArgumentException(
                sprintf('the field %s opens each comparison once', $name),
            );
        }

        if (array_unique($choices) !== $choices) {
            throw new InvalidArgumentException(
                sprintf('the field %s names each choice once', $name),
            );
        }

        if ((FieldKind::Choice === $kind) !== ([] !== $choices)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a field of choices names one at least, and no other field names any: %s',
                    $name,
                ),
            );
        }
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    /**
     * whether a client may make the comparison on the field
     */
    public function opens(Comparison $comparison): bool
    {
        return in_array($comparison, $this->comparisons, true);
    }

    /**
     * whether a query may sort on it: the field opens the sort,
     * and its kind has an order, as every kind but a reason has,
     * which is kept in no language
     */
    public function isSortable(): bool
    {
        return $this->opensSort && FieldKind::Reason !== $this->kind;
    }

    /**
     * whether the value is one the field may hold, null aside
     */
    public function holds(mixed $value): bool
    {
        return match ($this->kind) {
            FieldKind::Moment  => $value instanceof DateTimeImmutable,
            FieldKind::Number  => is_int($value),
            FieldKind::Text    => is_string($value),
            FieldKind::Choice  => in_array($value, $this->choices, true),
            FieldKind::Boolean => is_bool($value),
            FieldKind::Reason  => false,
        };
    }

    /**
     * which of two values comes first in the order of the field:
     * no value before any, a number and a moment by its size, a moment
     * to the second, as the interfaces write one, no before yes,
     * and text byte by byte
     *
     * @return int below 0, 0 or above 0, as `<=>` gives it
     */
    public function compare(
        int|string|bool|DateTimeImmutable|null $left,
        int|string|bool|DateTimeImmutable|null $right,
    ): int {
        if (null === $left || null === $right) {
            return (null !== $left) <=> (null !== $right);
        }

        $first  = self::scalar($left);
        $second = self::scalar($right);

        return is_int($first) && is_int($second)
            ? $first <=> $second
            : strcmp((string) $first, (string) $second);
    }

    /**
     * a value as what its order is read from: a moment as its seconds,
     * a yes or no as 1 or 0
     */
    private static function scalar(
        int|string|bool|DateTimeImmutable $value,
    ): int|string {
        if ($value instanceof DateTimeImmutable) {
            return $value->getTimestamp();
        }

        return is_bool($value) ? (int) $value : $value;
    }
}
