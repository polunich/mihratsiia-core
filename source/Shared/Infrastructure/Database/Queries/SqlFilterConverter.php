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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries;

use Closure;
use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AllOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AnyOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Condition;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FilterVisitor;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Not;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;

/**
 * a filter as the condition of a statement. a condition on a null is null
 * in SQL: `WHERE`, `AND` and `OR` read it as false, as a filter does,
 * and `NOT` alone does not, so what a `not` holds is coalesced to false.
 * every other condition stays bare, so an index of its column serves it.
 * a yes or no is compared as 1 or 0, as the server holds a boolean
 *
 * @implements FilterVisitor<Fragment>
 */
final readonly class SqlFilterConverter implements FilterVisitor
{
    /**
     * @param Closure(Field): literal-string $column the expression of a field
     *                                               in the statement
     */
    public function __construct(
        private Connection $connection,
        private Closure $column,
    ) {}

    #[Override]
    public function condition(Condition $condition): Fragment
    {
        $column      = ($this->column)($condition->field);
        $placeholder = match ($condition->field->kind) {
            FieldKind::Number, FieldKind::Boolean => '%d',
            default                               => '%s',
        };
        $values = array_map(self::argument(...), $condition->values());
        $value  = $values[0] ?? '';
        $isTrue = true === $condition->operand;

        return match ($condition->comparison) {
            Comparison::Equal => new Fragment(
                $column . ' = ' . $placeholder,
                [$value],
            ),
            Comparison::Less => new Fragment(
                $column . ' < ' . $placeholder,
                [$value],
            ),
            Comparison::Greater => new Fragment(
                $column . ' > ' . $placeholder,
                [$value],
            ),
            Comparison::In     => self::oneOf($column, $placeholder, $values),
            Comparison::IsNull => new Fragment(
                $column . ($isTrue ? ' IS NULL' : ' IS NOT NULL'),
            ),
            // the server lowers both sides, by the same rules
            Comparison::ContainsIgnoringCase => new Fragment(
                'LOWER(' . $column . ') LIKE LOWER(%s)',
                [
                    $this->connection->containing(
                        is_string($value) ? $value : '',
                    ),
                ],
            ),
        };
    }

    #[Override]
    public function allOf(AllOf $filter): Fragment
    {
        return $this->joined(' AND ', $filter->filters);
    }

    #[Override]
    public function anyOf(AnyOf $filter): Fragment
    {
        return $this->joined(' OR ', $filter->filters);
    }

    #[Override]
    public function not(Not $filter): Fragment
    {
        return Fragment::joined(
            '',
            'NOT COALESCE(',
            $filter->filter->accept($this),
            ', 0)',
        );
    }

    /**
     * @param literal-string $joint
     * @param non-empty-list<Filter> $filters
     */
    private function joined(string $joint, array $filters): Fragment
    {
        return Fragment::joined(
            '',
            '(',
            Fragment::joined(
                $joint,
                ...array_map(
                    fn(Filter $filter): Fragment => $filter->accept($this),
                    $filters,
                ),
            ),
            ')',
        );
    }

    /**
     * a value as the statement takes it: a yes or no as 1 or 0
     */
    private static function argument(
        int|string|bool|DateTimeImmutable $value,
    ): int|string|DateTimeImmutable {
        return is_bool($value) ? (int) $value : $value;
    }

    /**
     * the condition that the column holds one of the values,
     * false where there are none
     *
     * @param literal-string $column
     * @param '%d'|'%s' $placeholder
     * @param list<int|string|DateTimeImmutable> $values
     */
    private static function oneOf(
        string $column,
        string $placeholder,
        array $values,
    ): Fragment {
        if ([] === $values) {
            return new Fragment('0');
        }

        return new Fragment(
            $column . ' IN (' . self::placeholders($placeholder, $values) . ')',
            $values,
        );
    }

    /**
     * @param '%d'|'%s' $placeholder
     * @param list<mixed> $values
     *
     * @return literal-string
     */
    private static function placeholders(
        string $placeholder,
        array $values,
    ): string {
        return implode(', ', array_fill(0, count($values), $placeholder));
    }
}
