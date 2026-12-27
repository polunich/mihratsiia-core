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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Sites;

use InvalidArgumentException;

/**
 * the id wordpress gives a network of sites. an installation holds one network,
 * or several, each with its own sites, options and administrators;
 * a single site counts as the one site of the network 1
 *
 * @api
 */
final readonly class NetworkId
{
    /**
     * @internal
     */
    public const int MINIMUM = 1;

    /**
     * the decimal digits of the ids from `MINIMUM` on,
     * as a bare pattern to embed: no delimiters, anchors or capturing group
     *
     * @internal
     */
    public const string PATTERN = '[1-9][0-9]*';

    /**
     * @throws InvalidArgumentException when the value is below `MINIMUM`
     *
     * @api
     */
    public function __construct(
        public int $value,
    ) {
        if ($value < self::MINIMUM) {
            throw new InvalidArgumentException(
                sprintf(
                    'a network id is %d or more, %d given',
                    self::MINIMUM,
                    $value,
                ),
            );
        }
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
