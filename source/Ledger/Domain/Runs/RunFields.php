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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the fields of a run a query names
 *
 * @internal
 */
final readonly class RunFields
{
    private function __construct() {}

    public static function id(): Field
    {
        return new Field('id', FieldKind::Number, []);
    }

    /**
     * null for a run that did not finish. a query only filters on it:
     * a sort of the runs is one of the migrations as well, by the run
     * that last wrote them, and they know the id of that run alone
     */
    public static function conclusion(): Field
    {
        return new Field(
            'conclusion',
            FieldKind::Choice,
            [Comparison::Equal, Comparison::In, Comparison::IsNull],
            array_column(Conclusion::cases(), 'value'),
            opensSort: false,
        );
    }

    /**
     * the runs that came to one of the conclusions, null among them keeping
     * a run that did not finish
     *
     * @param list<Conclusion|null> $conclusions
     */
    public static function concluded(array $conclusions): Filter
    {
        return Filter::oneOf(
            self::conclusion(),
            array_map(
                static fn(?Conclusion $conclusion): ?string
                    => $conclusion?->value,
                $conclusions,
            ),
        );
    }

    public static function all(): Fields
    {
        return new Fields(self::id(), self::conclusion());
    }
}
