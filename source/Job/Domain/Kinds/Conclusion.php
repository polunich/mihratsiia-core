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

namespace Polunich\Mihratsiia\Core\Job\Domain\Kinds;

use Polunich\Mihratsiia\Core\Shared\Domain\Exhaustive;

/**
 * what a site or a job came to, as one word for the operator:
 * success, a warning to read, or an error to act on
 *
 * @api
 */
#[Exhaustive]
enum Conclusion: string
{
    case Success = 'success';
    case Warning = 'warning';
    case Error   = 'error';

    /**
     * the graver of the two: an error over a warning, a warning over success
     *
     * @internal
     */
    public function graver(self $other): self
    {
        return $this->gravity() >= $other->gravity() ? $this : $other;
    }

    private function gravity(): int
    {
        return match ($this) {
            self::Success => 0,
            self::Warning => 1,
            self::Error   => 2,
        };
    }
}
