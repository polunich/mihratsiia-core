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

use Override;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Codec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NumberCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ViolationCode;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * @internal a number more than 0.
 *           the bound of a `NumberCodec` belongs to its range,
 *           so its schema tells 0 as the least, and a member of this codec says
 *           in its description that 0 is refused
 *
 * @implements Codec<float>
 */
final readonly class PositiveNumberCodec implements Codec
{
    private NumberCodec $number;

    public function __construct()
    {
        $this->number = new NumberCodec(0.0);
    }

    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): float {
        $number = $this->number->decode($input, $pointer, $visibilityFilter);

        if (0.0 === $number) {
            throw new DecodeException([
                ViolationCode::ValueRejected->at($pointer),
            ]);
        }

        return $number;
    }

    #[Override]
    public function encode(mixed $value): float
    {
        return $this->number->encode($value);
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return $this->number->schema($visibilityFilter);
    }
}
