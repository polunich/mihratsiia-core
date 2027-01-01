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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use ValueError;

/**
 * the columns `target_kind` and `target_id`, by which a row names a target
 */
final class TargetColumns
{
    private function __construct() {}

    /**
     * @return array{string, int} in the order of the columns
     */
    public static function values(Target $target): array
    {
        return [$target->kind()->value, $target->id()];
    }

    /**
     * the target a row names, read within `Row::read()`,
     * which tells the table where it names none
     *
     * @throws InvalidArgumentException
     * @throws ValueError
     */
    public static function target(Row $row): Target
    {
        return Target::of(
            TargetKind::from($row->text('target_kind')),
            $row->integer('target_id'),
        );
    }
}
