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
 * the id an extension registers under
 *
 * @api
 */
final readonly class ExtensionId
{
    /**
     * the longest slug of wordpress, the width of `post_name` in its posts,
     * where the plugin directory keeps the slug of a plugin:
     * every plugin published there may register under its slug
     */
    public const int MAXIMUM_LENGTH = 200;

    /**
     * the rule as a bare pattern to embed: no delimiters,
     * anchors or capturing group
     */
    public const string PATTERN = '[a-z0-9][a-z0-9_-]{0,'
        . (self::MAXIMUM_LENGTH - 1) . '}';

    /**
     * the rule in words, for a message that refuses an id
     */
    public const string RULE = '1 to ' . self::MAXIMUM_LENGTH
        . ' characters of a-z, 0-9, "_" and "-",'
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
                    'an extension id is %s, "%s" given',
                    self::RULE,
                    $value,
                ),
            );
        }
    }

    /**
     * @param list<string> $values
     *
     * @return list<self> in the order given
     *
     * @throws InvalidArgumentException when a value breaks `RULE`
     *
     * @internal
     */
    public static function fromValues(array $values): array
    {
        return array_map(
            static fn(string $value): self => new self($value),
            $values,
        );
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
