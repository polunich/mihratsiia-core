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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AllOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AnyOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Condition;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FilterVisitor;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Not;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;

/**
 * @internal a filter written as `FilterCodec` reads one
 *
 * @implements FilterVisitor<array<string, mixed>>
 */
final readonly class FilterEncoder implements FilterVisitor
{
    #[Override]
    public function condition(Condition $condition): array
    {
        $operand = is_array($condition->operand)
            ? array_map(self::value(...), $condition->operand)
            : self::value($condition->operand);

        $encoded = [FilterCodec::operator($condition->comparison) => $operand];

        // a field named by a path is written in the objects of its steps,
        // the last step innermost
        foreach (array_reverse(
            explode('.', $condition->field->name),
        ) as $step) {
            $encoded = [$step => $encoded];
        }

        return $encoded;
    }

    #[Override]
    public function allOf(AllOf $filter): array
    {
        return ['@and' => $this->encoded($filter->filters)];
    }

    #[Override]
    public function anyOf(AnyOf $filter): array
    {
        return ['@or' => $this->encoded($filter->filters)];
    }

    #[Override]
    public function not(Not $filter): array
    {
        return ['@not' => $filter->filter->accept($this)];
    }

    /**
     * @param non-empty-list<Filter> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function encoded(array $filters): array
    {
        return array_map(
            fn(Filter $filter): array => $filter->accept($this),
            $filters,
        );
    }

    /**
     * a value as a filter writes it: a moment as the REST API writes one
     */
    private static function value(
        int|string|bool|DateTimeImmutable $value,
    ): int|string|bool {
        return $value instanceof DateTimeImmutable
            ? new DateTimeCodec()->encode($value)
            : $value;
    }
}
