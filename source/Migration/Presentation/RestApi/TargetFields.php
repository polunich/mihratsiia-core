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

namespace Polunich\Mihratsiia\Core\Migration\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;

/**
 * @internal how a resource tells the target it is of
 */
final class TargetFields
{
    private function __construct() {}

    /**
     * the attribute `targetKind`
     *
     * @template T of object
     *
     * @param Closure(T): TargetKind $kind
     */
    public static function kind(Closure $kind): Attribute
    {
        return Attribute::make('targetKind', new EnumCodec(TargetKind::class))
            ->accessor($kind);
    }

    /**
     * the site of the target, as the id of a resource;
     * null where the target is above the sites, or there is none
     */
    public static function siteId(?Target $target): ?string
    {
        $siteId = $target?->siteId;

        return null === $siteId ? null : (string) $siteId->value;
    }
}
