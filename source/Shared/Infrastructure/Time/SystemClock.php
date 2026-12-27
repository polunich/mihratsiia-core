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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Time;

use DateTimeImmutable;
use Override;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * the wall clock in UTC, to the whole second, as `Moment` stores a moment:
 * a moment reads back from its column equal to itself
 */
final readonly class SystemClock implements ClockInterface
{
    /**
     * a moment made from the seconds since the epoch is in UTC
     */
    #[Override]
    public function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromTimestamp(time());
    }
}
