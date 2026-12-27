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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AllOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\AnyOf;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Condition;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FilterVisitor;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Not;

/**
 * the fields a filter compares, as often as it names them
 *
 * @implements FilterVisitor<list<Field>>
 */
final readonly class NamedFields implements FilterVisitor
{
    #[Override]
    public function condition(Condition $condition): array
    {
        return [$condition->field];
    }

    #[Override]
    public function allOf(AllOf $filter): array
    {
        return $this->joined($filter->filters);
    }

    #[Override]
    public function anyOf(AnyOf $filter): array
    {
        return $this->joined($filter->filters);
    }

    #[Override]
    public function not(Not $filter): array
    {
        return $filter->filter->accept($this);
    }

    /**
     * @param non-empty-list<Filter> $filters
     *
     * @return list<Field>
     */
    private function joined(array $filters): array
    {
        return array_merge(
            ...array_map(
                fn(Filter $filter): array => $filter->accept($this),
                $filters,
            ),
        );
    }
}
