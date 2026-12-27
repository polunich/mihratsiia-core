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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use RuntimeException;

/**
 * a step of a batched migration returned a cursor
 * longer than the ledger keeps
 *
 * @internal
 */
final class CursorTooLongException extends RuntimeException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function ofLength(
        int $cursorBytes,
        int $longestBytes,
    ): self {
        return new self(
            sprintf(
                'the step returned a cursor of %d bytes, past the %d the ledger keeps; keep what it holds in a table of the extension and return a reference to it, such as an id',
                $cursorBytes,
                $longestBytes,
            ),
        );
    }
}
