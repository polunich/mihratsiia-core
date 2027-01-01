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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Identity;

use InvalidArgumentException;

/**
 * the name of a seed, the file name without `.php`,
 * unique within its extension. the seeds of a target run in name order
 *
 * @api
 */
final readonly class SeedName
{
    /**
     * the 255 bytes that linux takes for the name of a file (`NAME_MAX`),
     * less the 4 of `.php`
     */
    public const int MAXIMUM_LENGTH = 251;

    /**
     * the rule as a bare pattern to embed: no delimiters,
     * anchors or capturing group
     */
    public const string PATTERN = '[A-Za-z0-9][A-Za-z0-9_-]{0,'
        . (self::MAXIMUM_LENGTH - 1) . '}';

    /**
     * the rule in words, for a message that refuses a name
     */
    public const string RULE = '1 to ' . self::MAXIMUM_LENGTH
        . ' characters of a-z, A-Z, 0-9, "_" and "-",'
        . ' starting with a letter or digit';

    /**
     * @throws InvalidArgumentException when the value breaks `RULE`
     */
    public function __construct(
        public string $value,
    ) {
        if (1 !== preg_match('/^' . self::PATTERN . '$/D', $value)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a seed name is %s, "%s" given',
                    self::RULE,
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
