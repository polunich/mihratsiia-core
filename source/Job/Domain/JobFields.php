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

namespace Polunich\Mihratsiia\Core\Job\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the fields of a job a query names
 *
 * @internal
 */
final readonly class JobFields
{
    private function __construct() {}

    public static function id(): Field
    {
        return new Field('id', FieldKind::Number, []);
    }

    public static function startTime(): Field
    {
        return new Field('startTime', FieldKind::Moment, []);
    }

    /**
     * null for a job that never finished, a running or an abandoned one
     */
    public static function finishTime(): Field
    {
        return new Field(
            'finishTime',
            FieldKind::Moment,
            [Comparison::IsNull],
        );
    }

    /**
     * the jobs that finished alone, or those that did not
     */
    public static function finished(bool $isFinished): Filter
    {
        return Filter::where(
            self::finishTime(),
            Comparison::IsNull,
            ! $isFinished,
        );
    }

    public static function all(): Fields
    {
        return new Fields(self::id(), self::startTime(), self::finishTime());
    }
}
