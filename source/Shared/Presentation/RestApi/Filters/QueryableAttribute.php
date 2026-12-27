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

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;

/**
 * @internal an attribute of a type opened to a query
 *           as its field of the core is:
 *           sorted on where the field has an order,
 *           and filtered by the operators of the comparisons it opens
 */
final class QueryableAttribute
{
    private function __construct() {}

    public static function of(Attribute $attribute, Field $field): Attribute
    {
        if ($field->isSortable()) {
            $attribute->sortable();
        }

        if ([] !== $field->comparisons) {
            $attribute->filter(...FilterCodec::operators($field));
        }

        return $attribute;
    }
}
