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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Outcomes;

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the fields of the outcome of a seed that a query names
 *
 * @internal
 */
final readonly class OutcomeFields
{
    private function __construct() {}

    /**
     * the number of the outcome, which grows in the order the seeds began
     */
    public static function id(): Field
    {
        return new Field('id', FieldKind::Number, []);
    }

    public static function state(): Field
    {
        return new Field(
            'state',
            FieldKind::Choice,
            [Comparison::Equal, Comparison::In],
            array_column(State::cases(), 'value'),
        );
    }

    /**
     * the outcomes in one of the states
     *
     * @param list<State> $states
     */
    public static function inStates(array $states): Filter
    {
        return Filter::oneOf(
            self::state(),
            array_map(
                static fn(State $state): string => $state->value,
                $states,
            ),
        );
    }

    public static function all(): Fields
    {
        return new Fields(self::id(), self::state());
    }
}
