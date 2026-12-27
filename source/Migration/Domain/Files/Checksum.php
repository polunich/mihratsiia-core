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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Files;

use InvalidArgumentException;

/**
 * the checksum of the contents of a migration file
 *
 * @api
 */
final readonly class Checksum
{
    /**
     * the hex digits of a hash of `ALGORITHM`, which a constant cannot compute
     *
     * @internal
     */
    public const int LENGTH = 64;

    /**
     * the rule in words, for a message that refuses a checksum
     *
     * @internal
     */
    public const string RULE = self::LENGTH . ' lowercase hex characters';

    private const string ALGORITHM = 'sha256';

    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    /**
     * @throws InvalidArgumentException when the value breaks `RULE`
     */
    public function __construct(
        public string $value,
    ) {
        if (1 !== preg_match('/^[0-9a-f]{' . self::LENGTH . '}$/D', $value)) {
            throw new InvalidArgumentException(
                sprintf('a checksum is %s, "%s" given', self::RULE, $value),
            );
        }
    }

    /**
     * `\r\n` is hashed as `\n` and a leading byte order mark is left out:
     * both belong to the checkout, so a clone with `core.autocrlf`
     * is not an edit of every file
     *
     * @internal
     */
    public static function of(string $contents): self
    {
        $normalized = str_replace("\r\n", "\n", $contents);

        if (str_starts_with($normalized, self::BYTE_ORDER_MARK)) {
            $normalized = substr($normalized, strlen(self::BYTE_ORDER_MARK));
        }

        return new self(hash(self::ALGORITHM, $normalized));
    }

    /**
     * false against none
     */
    public function equals(?self $other): bool
    {
        return $this->value === $other?->value;
    }
}
