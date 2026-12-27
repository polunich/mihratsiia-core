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

use JsonException;
use LogicException;

/**
 * the one writer and reader of JSON, always with `JSON_THROW_ON_ERROR`:
 * a failure throws where it happens instead of passing on a `false` or a `null`
 */
final class Json
{
    private function __construct() {}

    /**
     * takes arrays, scalars and null, with finite numbers and with text
     * in UTF-8 unless the flags substitute a byte of no character;
     * anything else is a defect
     *
     * @throws LogicException when JSON cannot hold the value
     */
    public static function encode(mixed $value, int $flags = 0): string
    {
        try {
            return json_encode($value, $flags | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new LogicException(
                sprintf(
                    'JSON cannot hold a value the Mihratsiia core encodes: %s',
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }
    }

    /**
     * an object is read as an array
     *
     * @throws JsonException
     */
    public static function decode(string $json): mixed
    {
        return json_decode(
            $json,
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * for text that may well be no JSON, where a failure is expected rather
     * than exceptional: `null` where it is none, as for the JSON `null`
     *
     * @throws LogicException when text `json_validate()` accepted
     *                        cannot be decoded
     */
    public static function decodeIfValid(string $text): mixed
    {
        if (! json_validate($text)) {
            return null;
        }

        try {
            return self::decode($text);
        } catch (JsonException $exception) {
            throw new LogicException(
                'json_validate() accepted text that json_decode() refuses',
                0,
                $exception,
            );
        }
    }
}
