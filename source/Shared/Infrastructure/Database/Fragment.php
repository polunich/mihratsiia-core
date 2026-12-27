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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * SQL with the arguments of its placeholders, in order, one argument
 * to a placeholder. the placeholders are those of `wpdb::prepare()`, `%s`,
 * `%d`, `%f`, `%F` and `%i`; `%%` is a literal percent sign. a null takes `%s`
 * alone, the one placeholder `Connection::prepare()` can turn into `NULL`
 */
final readonly class Fragment
{
    /**
     * @param literal-string $sql
     * @param list<int|float|string|DateTimeImmutable|null> $arguments
     *
     * @throws InvalidArgumentException when placeholders and arguments differ
     *                                  in count, or a null
     *                                  takes another placeholder than `%s`
     */
    public function __construct(
        public string $sql,
        public array $arguments = [],
    ) {
        preg_match_all('/%%|%[sdfFi]/', $sql, $matches);

        $placeholders = array_values(
            array_filter(
                $matches[0],
                static fn(string $match): bool => '%%' !== $match,
            ),
        );

        if (count($placeholders) !== count($arguments)) {
            throw new InvalidArgumentException(
                sprintf(
                    '%d placeholders take %d arguments',
                    count($placeholders),
                    count($arguments),
                ),
            );
        }

        foreach ($arguments as $index => $argument) {
            if (null === $argument && '%s' !== $placeholders[$index]) {
                throw new InvalidArgumentException(
                    sprintf(
                        'a null takes a %%s placeholder, argument %d takes %s',
                        $index,
                        $placeholders[$index],
                    ),
                );
            }
        }
    }

    /**
     * a string part is SQL with no placeholder
     *
     * @param literal-string $separator
     * @param self|literal-string ...$parts
     */
    public static function joined(
        string $separator,
        self|string ...$parts,
    ): self {
        $fragments = array_values(array_map(self::fromPart(...), $parts));

        return new self(
            implode(
                $separator,
                array_map(
                    static fn(self $fragment): string => $fragment->sql,
                    $fragments,
                ),
            ),
            array_merge(
                ...array_map(
                    static fn(self $fragment): array => $fragment->arguments,
                    $fragments,
                ),
            ),
        );
    }

    /**
     * @param self|literal-string $part
     */
    private static function fromPart(self|string $part): self
    {
        if (is_string($part)) {
            return new self($part);
        }

        return $part;
    }
}
