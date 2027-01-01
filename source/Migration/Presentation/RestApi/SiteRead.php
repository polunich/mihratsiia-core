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

use Polunich\Mihratsiia\Core\Site\Presentation\RestApi\Declaration as SiteDeclaration;
use Polunich\Mihratsiia\Core\Site\Presentation\RestApi\UnreachedMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal a relationship that a process of a site reads,
 *           with the errors of that read
 */
final class SiteRead
{
    private function __construct() {}

    /**
     * @template TRelationship of ToMany|ToOne
     *
     * @param TRelationship $relationship
     * @param string ...$conflicts what else the read may conflict with,
     *                             each with its code
     *
     * @return TRelationship
     */
    public static function of(
        ToMany|ToOne $relationship,
        string ...$conflicts,
    ): ToMany|ToOne {
        $registeredWrongly = sprintf(
            InvalidExtensionMapper::DESCRIPTION,
            InvalidExtensionMapper::CODE,
        );

        return $relationship
            ->only(OperationKind::FetchRelated)
            ->notIncludable()
            ->notFilterable()
            ->errorResponse(
                OperationKind::FetchRelated,
                InvalidExtensionMapper::STATUS,
                implode('; ', [$registeredWrongly, ...$conflicts]),
            )
            ->errorResponse(
                OperationKind::FetchRelated,
                502,
                sprintf(
                    SiteDeclaration::LOOPBACK_FAILED,
                    'the route',
                    UnreachedMapper::CODE,
                ),
            );
    }
}
