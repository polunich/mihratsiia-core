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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Creation;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;

/**
 * what the author of a migration calls it, as `create_orders`:
 * the name of the migration without what the core puts before it
 */
final readonly class NameWords
{
    /**
     * the rule in words, for a message that refuses the words
     */
    private const string RULE = '1 or more characters of a-z, A-Z, 0-9'
        . ' and "_", without the date and the number, or the '
        . MigrationName::REPEATABLE_PREFIX . ', that go before them';

    /**
     * @throws InvalidArgumentException when the value breaks `RULE`
     */
    public function __construct(
        public string $value,
    ) {
        if (
            1 !== preg_match('/^[A-Za-z0-9_]+$/D', $value)
            || 1 === preg_match('/^' . MigrationName::PATTERN . '$/D', $value)
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'the words of a migration name are %s, "%s" given',
                    self::RULE,
                    $value,
                ),
            );
        }
    }
}
