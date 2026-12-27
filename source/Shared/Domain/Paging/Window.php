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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Paging;

use InvalidArgumentException;

final readonly class Window
{
    /**
     * @param int|null $limit null for every item from the offset on
     *
     * @throws InvalidArgumentException when the offset is below 0
     *                                  or the limit below 1
     */
    public function __construct(
        public int $offset = 0,
        public ?int $limit = null,
    ) {
        if ($offset < 0) {
            throw new InvalidArgumentException(
                sprintf(
                    'the offset of a window is not negative, %d given',
                    $offset,
                ),
            );
        }

        if (null !== $limit && $limit < 1) {
            throw new InvalidArgumentException(
                sprintf('a window reads at least one item, %d given', $limit),
            );
        }
    }
}
