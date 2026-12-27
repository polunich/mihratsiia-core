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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status;

use Polunich\Mihratsiia\Core\Shared\Domain\Exhaustive;

/**
 * whether an applied migration still matches its file;
 * no value while no row froze the checksum,
 * and none for an outdated repeatable migration, which `State::Outdated` tells
 *
 * @api
 */
#[Exhaustive]
enum ChecksumState: string
{
    case Matching   = 'matching';
    case Mismatched = 'mismatched';

    /**
     * @internal
     */
    public static function of(StatusEntry $entry): ?self
    {
        return match (true) {
            $entry->isInvalid()              => self::Mismatched,
            true === $entry->checksumMatches => self::Matching,
            default                          => null,
        };
    }
}
