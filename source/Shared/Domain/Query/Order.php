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

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Direction;

/**
 * one field a query is sorted by, and which way
 */
final readonly class Order
{
    /**
     * @throws InvalidArgumentException when the field has no order
     *                                  (`Field::isSortable()`)
     */
    public function __construct(
        public Field $field,
        public Direction $direction = Direction::Ascending,
    ) {
        if (! $field->isSortable()) {
            throw new InvalidArgumentException(
                sprintf(
                    'the field %s has no order, so nothing is sorted on it',
                    $field->name,
                ),
            );
        }
    }
}
