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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Refusals;

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;

/**
 * the fields of a refusal a job keeps that a query names
 *
 * @internal
 */
final readonly class RefusalFields
{
    private function __construct() {}

    /**
     * the number of the refusal, which grows in the order they were kept
     */
    public static function id(): Field
    {
        return new Field('id', FieldKind::Number, []);
    }

    public static function all(): Fields
    {
        return new Fields(self::id());
    }
}
