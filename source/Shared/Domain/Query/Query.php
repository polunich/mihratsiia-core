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

use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;

/**
 * which records to read, in which order, and which of them:
 * a filter, a sort and a window
 */
final readonly class Query
{
    /**
     * @param list<Order> $order the first field first; the reader ends it
     *                           where the fields leave two records equal
     */
    public function __construct(
        public ?Filter $filter = null,
        public array $order = [],
        public Window $window = new Window(),
        public bool $isTotalCountRequested = false,
    ) {}

    /**
     * the sort with the id of the records at its end, ascending,
     * where it does not name the id itself: no two records are equal by it,
     * so the windows of one query never overlap and leave none out
     *
     * @return list<Order>
     */
    public function orderEndingWith(Field $id): array
    {
        $namesId = array_any(
            $this->order,
            static fn(Order $part): bool => $part->field->equals($id),
        );

        return $namesId
            ? $this->order
            : [...$this->order, new Order($id)];
    }
}
