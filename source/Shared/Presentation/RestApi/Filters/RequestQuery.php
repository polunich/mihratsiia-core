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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Direction;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Order;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Sort\Direction as SortDirection;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\Sort\SortField;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;

/**
 * @internal the filter, the sort and the window a request of a collection asks
 *           for, as a query of the core.
 *           the conditions of a cursor are a part of the filter,
 *           so what reads the query whole reads on from a cursor
 */
final class RequestQuery
{
    private function __construct() {}

    /**
     * `$idOf` reads the id of a resource as the field `id` of the record
     * holds it; without it, that is the number its digits write
     *
     * @param (Closure(string): (int|string))|null $idOf
     *
     * @throws LogicException when the library passes a field the records
     *                        do not have
     */
    public static function of(
        CollectionQuery $query,
        Fields $fields,
        ?Closure $idOf = null,
    ): Query {
        return new Query(
            $query->filter?->accept(new RequestFilterConverter($fields, $idOf)),
            array_map(
                static fn(SortField $part): Order
                    => self::order($part, $fields),
                $query->sort->fields(),
            ),
            new Window($query->window->offset, $query->window->limit),
            isTotalCountRequested: $query->totalRequested,
        );
    }

    /**
     * the query of a collection of numbered records (`NumberedRecord`).
     * `$numberOf` reads the number in the id of a resource;
     * without it, that is the one its digits write
     *
     * @param (Closure(string): int)|null $numberOf
     *
     * @throws LogicException when the library passes another field
     */
    public static function ofNumbered(
        CollectionQuery $query,
        ?Closure $numberOf = null,
    ): Query {
        return self::of($query, NumberedRecord::fields(), $numberOf);
    }

    /**
     * @throws LogicException when the records have no field of the name
     */
    private static function order(SortField $part, Fields $fields): Order
    {
        $name  = $part->field->toString();
        $field = $fields->named($name);

        if (null === $field) {
            throw new LogicException(
                sprintf('the sort %s is not opened', $name),
            );
        }

        return new Order($field, match ($part->direction) {
            SortDirection::Ascending  => Direction::Ascending,
            SortDirection::Descending => Direction::Descending,
        });
    }
}
