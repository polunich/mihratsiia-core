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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi;

use InvalidArgumentException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Presentation\WholeNumber;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\SegmentCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ViolationCode;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * the id of a record named by two numbers:
 * `<first>~<second>`, as `<job>~<site>` for a site of a job. every character
 * is unreserved in a URL, so the id stands in a path segment as it is.
 * a pair of numbers has one id: a leading zero and a number
 * past `PHP_INT_MAX` are refused, since the integers read from them
 * are those of another id
 */
final readonly class PairIdCodec implements SegmentCodec
{
    private const string SEPARATOR = '~';

    private const string SEGMENT = '[1-9][0-9]*' . self::SEPARATOR
        . '(?:0|[1-9][0-9]*)';

    private const string SCHEMA_PATTERN = '^' . self::SEGMENT . '$';

    public static function of(int $first, int $second): string
    {
        return $first . self::SEPARATOR . $second;
    }

    /**
     * the two numbers of a pair id, in the order `of()` joins them
     *
     * @return array{int, int}
     *
     * @throws InvalidArgumentException when the id is no pair id
     */
    public static function numbers(string $id): array
    {
        $numbers = self::read($id);

        if (null === $numbers) {
            throw self::refusal($id);
        }

        return $numbers;
    }

    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): string {
        if (! is_string($input) || ! self::isPair($input)) {
            throw new DecodeException([
                ViolationCode::PatternMismatch->at(
                    $pointer,
                    self::SCHEMA_PATTERN,
                ),
            ]);
        }

        if (null === self::read($input)) {
            throw new DecodeException([
                ViolationCode::ValueRejected->at($pointer),
            ]);
        }

        return $input;
    }

    #[Override]
    public function encode(mixed $value): string
    {
        if (! is_string($value) || null === self::read($value)) {
            throw self::refusal($value);
        }

        return $value;
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return new StringCodec(pattern: self::SCHEMA_PATTERN)
            ->schema($visibilityFilter);
    }

    #[Override]
    public function segmentPattern(): string
    {
        return self::SEGMENT;
    }

    private static function isPair(string $id): bool
    {
        return 1 === preg_match('/' . self::SCHEMA_PATTERN . '/D', $id);
    }

    /**
     * @return array{int, int}|null none where the id is no pair of numbers
     *                              that integers hold
     */
    private static function read(string $id): ?array
    {
        if (! self::isPair($id)) {
            return null;
        }

        [$first, $second] = array_map(
            WholeNumber::nonNegative(...),
            explode(self::SEPARATOR, $id, 2),
        );

        return null === $first || null === $second ? null : [$first, $second];
    }

    private static function refusal(mixed $id): InvalidArgumentException
    {
        return new InvalidArgumentException(
            sprintf(
                'a pair id is two numbers up to %d joined by "%s", %s given',
                PHP_INT_MAX,
                self::SEPARATOR,
                is_string($id) ? '"' . $id . '"' : get_debug_type($id),
            ),
        );
    }
}
