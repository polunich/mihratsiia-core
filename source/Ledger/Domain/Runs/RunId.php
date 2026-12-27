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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

use InvalidArgumentException;

/**
 * the number of a run of any kind, which the rows of the ledger it wrote name
 *
 * @api
 */
final readonly class RunId
{
    /**
     * @internal
     */
    public const int MINIMUM = 1;

    /**
     * @throws InvalidArgumentException when the value is below `MINIMUM`
     */
    public function __construct(
        public int $value,
    ) {
        if ($value < self::MINIMUM) {
            throw new InvalidArgumentException(
                sprintf(
                    'a run id is %d or more, %d given',
                    self::MINIMUM,
                    $value,
                ),
            );
        }
    }

    /**
     * the id after the highest of those taken, `MINIMUM` where none is
     *
     * @internal
     */
    public static function following(?self ...$taken): self
    {
        return new self(
            max([
                0,
                ...array_map(
                    static fn(?self $id): int => $id->value ?? 0,
                    $taken,
                ),
            ]) + 1,
        );
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * the purpose of the lock the run holds while it executes.
     * the id is in hex: 16 digits hold any int,
     * so the purpose of any id stays within `Lock::MAXIMUM_PURPOSE_LENGTH`
     *
     * @internal
     */
    public function lockPurpose(): string
    {
        return 'run_' . dechex($this->value);
    }
}
