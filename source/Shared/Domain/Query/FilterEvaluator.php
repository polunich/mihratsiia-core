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
use Override;

/**
 * whether a filter keeps one record, read by the value each field has in it.
 * text is searched ignoring the case of ASCII letters alone,
 * which needs no extension of PHP
 *
 * @implements FilterVisitor<bool>
 */
final readonly class FilterEvaluator implements FilterVisitor
{
    /**
     * `$valueOf` gives the value of a field in the record,
     * null where it has none
     *
     * @param Closure(Field): (int|string|bool|DateTimeImmutable|null) $valueOf
     */
    public function __construct(
        private Closure $valueOf,
    ) {}

    #[Override]
    public function condition(Condition $condition): bool
    {
        $value = ($this->valueOf)($condition->field);

        if (Comparison::IsNull === $condition->comparison) {
            return (null === $value) === $condition->operand;
        }

        return null !== $value && array_any(
            $condition->values(),
            static fn(int|string|bool|DateTimeImmutable $operand): bool
                => self::matches($condition, $value, $operand),
        );
    }

    #[Override]
    public function allOf(AllOf $filter): bool
    {
        return array_all(
            $filter->filters,
            fn(Filter $part): bool => $part->accept($this),
        );
    }

    #[Override]
    public function anyOf(AnyOf $filter): bool
    {
        return array_any(
            $filter->filters,
            fn(Filter $part): bool => $part->accept($this),
        );
    }

    #[Override]
    public function not(Not $filter): bool
    {
        return ! $filter->filter->accept($this);
    }

    /**
     * whether the comparison of the condition holds
     * between a value and one operand
     */
    private static function matches(
        Condition $condition,
        int|string|bool|DateTimeImmutable $value,
        int|string|bool|DateTimeImmutable $operand,
    ): bool {
        $order = $condition->field->compare($value, $operand);

        return match ($condition->comparison) {
            Comparison::Equal, Comparison::In => 0 === $order,
            Comparison::Less                  => $order < 0,
            Comparison::Greater               => $order > 0,
            Comparison::IsNull                => false,
            Comparison::ContainsIgnoringCase  => is_string($value)
                && is_string($operand)
                && str_contains(strtolower($value), strtolower($operand)),
        };
    }
}
