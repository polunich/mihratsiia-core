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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use InvalidArgumentException;

/**
 * what any process can read about a registration, in one value
 * (`Fingerprints`). kept with the registration as its site was checked,
 * it tells whether anything the check read has changed since
 *
 * @internal
 */
final readonly class Fingerprint
{
    /**
     * the digest of the facts, as PHP's `hash()` names it
     */
    private const string ALGORITHM = 'sha256';

    /**
     * the length of the digest in hex digits
     */
    public const int LENGTH = 64;

    /**
     * @param string $value the digest, `LENGTH` lowercase hex digits
     *
     * @throws InvalidArgumentException when the value is no such digest
     */
    public function __construct(
        public string $value,
    ) {
        if (1 !== preg_match('/^[0-9a-f]{' . self::LENGTH . '}$/D', $value)) {
            throw new InvalidArgumentException(
                sprintf(
                    'a fingerprint is %d lowercase hex digits, "%s" given',
                    self::LENGTH,
                    $value,
                ),
            );
        }
    }

    /**
     * @param list<string> $facts each a line, in a fixed order
     */
    public static function of(array $facts): self
    {
        return new self(hash(self::ALGORITHM, implode("\n", $facts)));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
