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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Identity;

use InvalidArgumentException;

/**
 * the name of a migration,
 * the file name without `.php`, unique within its extension.
 * a versioned one starts with its date,
 * so name order is the order of authoring;
 * a repeatable one starts with `REPEATABLE_PREFIX`
 *
 * @api
 */
final readonly class MigrationName
{
    /**
     * the 255 bytes that linux takes for the name of a file (`NAME_MAX`),
     * less the 4 of `.php`
     */
    public const int MAXIMUM_LENGTH = 251;

    public const string REPEATABLE_PREFIX = 'R__';

    /**
     * the rule as a bare pattern to embed: no delimiters,
     * anchors or capturing group. it bounds no length,
     * which the two prefixes of different lengths would split
     */
    public const string PATTERN = '(?:[0-9]{4}_[0-9]{2}_[0-9]{2}_|'
        . self::REPEATABLE_PREFIX . ')[A-Za-z0-9_]+';

    /**
     * the rule in words, for a message that refuses a name
     */
    public const string RULE = '<yyyy>_<mm>_<dd>_<name>, or '
        . self::REPEATABLE_PREFIX
        . '<name> for a repeatable one, in a-z, A-Z, 0-9 and "_", '
        . self::MAXIMUM_LENGTH . ' characters at most';

    /**
     * @throws InvalidArgumentException when the value breaks `RULE`
     */
    public function __construct(
        public string $value,
    ) {
        if (
            strlen($value) > self::MAXIMUM_LENGTH
            || 1 !== preg_match('/^' . self::PATTERN . '$/D', $value)
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'a migration name is %s, "%s" given',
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
