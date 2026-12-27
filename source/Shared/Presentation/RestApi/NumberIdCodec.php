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
use Polunich\Mihratsiia\Core\Shared\Presentation\WholeNumber;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DigitsCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\SegmentCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ViolationCode;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * the id of a record named by a number. digits past `PHP_INT_MAX`
 * are refused as they are read, so an id cast to an integer
 * is the number it writes and never that of another record;
 * no record has such an id, since every one is an integer
 *
 * @internal
 */
final readonly class NumberIdCodec implements SegmentCodec
{
    private DigitsCodec $digits;

    public function __construct()
    {
        $this->digits = new DigitsCodec();
    }

    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): string {
        $digits = $this->digits->decode($input, $pointer, $visibilityFilter);

        if (null === WholeNumber::nonNegative($digits)) {
            throw new DecodeException([
                ViolationCode::ValueRejected->at($pointer),
            ]);
        }

        return $digits;
    }

    #[Override]
    public function encode(mixed $value): string
    {
        return $this->digits->encode($value);
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return $this->digits->schema($visibilityFilter);
    }

    #[Override]
    public function segmentPattern(): string
    {
        return $this->digits->segmentPattern();
    }
}
