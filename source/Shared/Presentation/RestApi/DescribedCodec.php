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
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Codec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Pointer;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * @internal a codec with what its value means in the contract,
 *           for a member no attribute declares:
 *           `Attribute::description()` describes the member of a resource
 *           alone. the description is an annotation of JSON schema,
 *           so the codec reads, writes and describes the value
 *           as the inner one does, for the phases of the filter it is given
 *
 * @template-covariant T
 *
 * @implements Codec<T>
 */
final readonly class DescribedCodec implements Codec
{
    /**
     * @param Codec<T> $inner
     */
    public function __construct(
        private Codec $inner,
        private string $description,
    ) {}

    /**
     * @return T
     */
    #[Override]
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): mixed {
        return $this->inner->decode($input, $pointer, $visibilityFilter);
    }

    #[Override]
    public function encode(mixed $value): mixed
    {
        return $this->inner->encode($value);
    }

    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return $this->inner
            ->schema($visibilityFilter)
            ->withAnnotations(description: $this->description);
    }
}
