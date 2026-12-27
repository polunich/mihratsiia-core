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

namespace Polunich\Mihratsiia\Core\Shared\Presentation\RestApi;

use Override;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ConstCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\SegmentCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * the id of a record there is one of: always the same word
 */
final readonly class ConstantIdCodec implements SegmentCodec
{
    /**
     * @var ConstCodec<non-empty-string>
     */
    private ConstCodec $codec;

    /**
     * @param non-empty-string $id
     */
    public function __construct(private string $id)
    {
        $this->codec = new ConstCodec($id);
    }

    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): string {
        return $this->codec->decode($input, $pointer, $visibilityFilter);
    }

    #[Override]
    public function encode(mixed $value): string
    {
        return $this->codec->encode($value);
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return $this->codec->schema($visibilityFilter);
    }

    /**
     * the id as the pattern of a path sees it, percent-encoded
     */
    #[Override]
    public function segmentPattern(): string
    {
        return preg_quote(rawurlencode($this->id));
    }
}
