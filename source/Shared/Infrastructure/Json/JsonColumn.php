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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Json;

use Closure;
use JsonException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Throwable;

/**
 * a value kept as JSON in a column of the core's tables.
 * a character past ASCII goes in as its `\uXXXX` escape, so the JSON is ASCII,
 * which every charset of a database holds and `wpdb` never strips or refuses;
 * a byte of no character goes in as U+FFFD rather than failing the encoding
 */
final class JsonColumn
{
    private const int FLAGS
        = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    private function __construct() {}

    public static function encoded(mixed $value): string
    {
        return Json::encode($value, self::FLAGS);
    }

    /**
     * the value of the JSON a column keeps
     *
     * @throws DatabaseException when the column holds no JSON
     */
    public static function decoded(string $json): mixed
    {
        try {
            return Json::decode($json);
        } catch (JsonException $exception) {
            throw new DatabaseException(
                sprintf(
                    'a column of the tables of the Mihratsiia core holds no JSON: %s',
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }
    }

    /**
     * the failure of a column whose JSON is none the core keeps there
     *
     * @param Throwable|null $previous the exception of the reading,
     *                                 where it threw one
     */
    public static function unreadable(
        string $column,
        ?Throwable $previous = null,
    ): DatabaseException {
        return new DatabaseException(
            sprintf(
                'the column %s of the tables of the Mihratsiia core holds no value the core keeps there',
                $column,
            )
                . (null === $previous ? '' : ': ' . $previous->getMessage()),
            0,
            $previous,
        );
    }

    /**
     * the list as the column keeps it within its capacity (`Column`):
     * the trailing items that do not fit give way to one that counts them
     *
     * @param list<mixed> $items
     * @param Closure(int): mixed $leftOut the item standing for the given count
     *                                     of items left out
     *
     * @param-immediately-invoked-callable $leftOut
     */
    public static function encodedList(
        array $items,
        Closure $leftOut,
        int $capacityBytes,
    ): string {
        $json = self::encoded($items);

        if (strlen($json) <= $capacityBytes) {
            return $json;
        }

        $encoded = array_map(self::encoded(...), $items);
        $length  = strlen('[]');
        $kept    = 0;

        foreach ($encoded as $index => $item) {
            $marker = self::encoded($leftOut(count($items) - $index - 1));

            // the item, a comma, and the marker after it
            if (
                $length + strlen($item) + 1 + strlen($marker) > $capacityBytes
            ) {
                break;
            }

            $length += strlen($item) + 1;
            ++$kept;
        }

        return '[' . implode(
            ',',
            [
                ...array_slice($encoded, 0, $kept),
                self::encoded($leftOut(count($items) - $kept)),
            ],
        )
            . ']';
    }

    /**
     * the lines code logged, as the column keeps them within its capacity:
     * the trailing lines that do not fit give way to one that counts them
     *
     * @param list<string> $lines
     */
    public static function encodedLines(
        array $lines,
        int $capacityBytes,
    ): string {
        return self::encodedList(
            $lines,
            static fn(int $count): string
                => sprintf('(%d more line(s) were left out)', $count),
            $capacityBytes,
        );
    }

    /**
     * the reason as the column keeps it within its capacity (`Column`):
     * the longest text among its parameters gives way,
     * from its end, until it fits,
     * to the longest start of it that does, cut between characters.
     * the code and the numbers are what the reason is worded from,
     * so they are kept whole;
     * a long text is a message a program wrote, whose start tells the most
     *
     * @return ($reason is null ? null : string) null for no reason
     */
    public static function encodedReason(
        ?Reason $reason,
        int $capacityBytes,
    ): ?string {
        if (null === $reason) {
            return null;
        }

        $parameters = $reason->parameters;
        $json       = self::encoded(self::reasonFields($reason));

        while (strlen($json) > $capacityBytes) {
            $longest = self::longestText($parameters);

            if (null === $longest) {
                break;
            }

            $text  = (string) $parameters[$longest];
            $fits  = '';
            $lower = 0;
            $upper = strlen($text) - 1;

            // the escapes of JSON make the length it takes no multiple
            // of the bytes cut, so it is found by halving
            while ($lower <= $upper) {
                $middle               = intdiv($lower + $upper + 1, 2);
                $parameters[$longest] = self::longestStart($text, $middle);

                $cut = self::encodedWith($reason, $parameters);

                if (strlen($cut) <= $capacityBytes) {
                    $fits  = $parameters[$longest];
                    $lower = $middle + 1;
                } else {
                    $upper = $middle - 1;
                }
            }

            $parameters[$longest] = $fits;
            $json                 = self::encodedWith($reason, $parameters);
        }

        return $json;
    }

    /**
     * the reason with the parameters given in place of its own,
     * as the column keeps it
     *
     * @param array<string, string|int> $parameters
     */
    private static function encodedWith(
        Reason $reason,
        array $parameters,
    ): string {
        return self::encoded(
            self::reasonFields(new Reason($reason->code, $parameters)),
        );
    }

    /**
     * the reason the column keeps, null where it keeps none
     *
     * @throws DatabaseException when the column holds no JSON,
     *                           or JSON of no reason
     */
    public static function decodedReason(string $column, ?string $json): ?Reason
    {
        if (null === $json) {
            return null;
        }

        $reason = self::reason(self::decoded($json));

        if (null === $reason) {
            throw self::unreadable($column);
        }

        return $reason;
    }

    /**
     * the name of the longest text that is not empty, null where none is left
     *
     * @param array<string, string|int> $parameters
     */
    private static function longestText(array $parameters): ?string
    {
        $longest = null;

        foreach ($parameters as $name => $value) {
            if (
                is_string($value)
                && '' !== $value
                && (null === $longest || strlen($value) > strlen(
                    (string) $parameters[$longest],
                ))
            ) {
                $longest = $name;
            }
        }

        return $longest;
    }

    /**
     * the longest start of the UTF-8 text within the bytes,
     * cut between characters: a byte `10xxxxxx` continues the character
     * before it, so the cut moves back to the byte that starts that character.
     * a text within the bytes is given whole
     */
    public static function longestStart(string $text, int $bytes): string
    {
        if ($bytes >= strlen($text)) {
            return $text;
        }

        while ($bytes > 0 && 0x80 === (ord($text[$bytes]) & 0xC0)) {
            --$bytes;
        }

        return substr($text, 0, $bytes);
    }

    /**
     * a reason as JSON keeps it, inside a column or as a member
     * of what a column keeps
     *
     * @return array{code: string, parameters: array<string, string|int>}
     */
    public static function reasonFields(Reason $reason): array
    {
        return ['code' => $reason->code, 'parameters' => $reason->parameters];
    }

    /**
     * the reason `reasonFields()` gave, null for a value of no such form:
     * a code no qualified name, or a parameter of no name or of a value
     * a reason holds none of
     */
    public static function reason(mixed $fields): ?Reason
    {
        if (
            ! is_array($fields)
            || ! is_string($fields['code'] ?? null)
            || ! QualifiedName::isQualified($fields['code'])
            || ! is_array($fields['parameters'] ?? null)
        ) {
            return null;
        }

        $parameters = [];

        foreach ($fields['parameters'] as $name => $value) {
            if (! is_string($name) || ! (is_string($value) || is_int($value))) {
                return null;
            }

            $parameters[$name] = $value;
        }

        return new Reason($fields['code'], $parameters);
    }

    /**
     * the list the column keeps, empty where it keeps none
     *
     * @return list<mixed>
     *
     * @throws DatabaseException when the column holds no JSON,
     *                           or JSON of no list
     */
    public static function decodedList(string $column, ?string $json): array
    {
        if (null === $json) {
            return [];
        }

        $items = self::decoded($json);

        if (! is_array($items) || ! array_is_list($items)) {
            throw self::unreadable($column);
        }

        return $items;
    }

    /**
     * the list of texts the column keeps, empty where it keeps none
     *
     * @return list<string>
     *
     * @throws DatabaseException when the column holds no JSON,
     *                           or JSON of no list of texts
     */
    public static function decodedTexts(string $column, ?string $json): array
    {
        $texts = [];

        foreach (self::decodedList($column, $json) as $item) {
            if (! is_string($item)) {
                throw self::unreadable($column);
            }

            $texts[] = $item;
        }

        return $texts;
    }
}
