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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Wire;

use Polunich\Mihratsiia\Core\Site\Domain\Call;
use UnexpectedValueException;

/**
 * the calls of one kind and their answers as plain arrays, for JSON, and back,
 * written by the module that declares the kind and registered
 * with the wire (`Codec`)
 *
 * @template C of Call<A>
 * @template A of object
 */
interface CallCodec
{
    /**
     * the kind of the calls it writes (`Call::kind()`),
     * the key of a call on the wire
     */
    public function kind(): string;

    /**
     * the class of the calls of the kind
     *
     * @return class-string<C>
     */
    public function callClass(): string;

    /**
     * @param C $call
     *
     * @return array<string, mixed> the members of the call, no other
     */
    public function encodeCall(Call $call): array;

    /**
     * @param array<string, mixed> $fields
     *
     * @return C
     *
     * @throws UnexpectedValueException when the members
     *                                  are not those `encodeCall()` writes
     */
    public function decodeCall(array $fields): Call;

    /**
     * @param A $answer
     */
    public function encodeAnswer(object $answer): mixed;

    /**
     * @return A
     *
     * @throws UnexpectedValueException when the value
     *                                  is not what `encodeAnswer()` writes
     */
    public function decodeAnswer(mixed $value): object;
}
