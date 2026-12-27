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

namespace Polunich\Mihratsiia\Core\App\Presentation\RestApi;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Shared\Application\CurrentUser;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Access\EndpointAttempt;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Access\EndpointPermission;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Access\OperationAttempt;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Access\OperationPermission;

/**
 * lets the operator through, on every operation and endpoint of the REST API
 */
final readonly class OperatorPermission implements
    OperationPermission,
    EndpointPermission
{
    /**
     * @param Closure(): CurrentUser $currentUser asked as a request comes in,
     *                                            as the REST API is declared
     *                                            without calling wordpress
     */
    public function __construct(
        private Closure $currentUser,
    ) {}

    #[Override]
    public function allows(OperationAttempt|EndpointAttempt $attempt): bool
    {
        return ($this->currentUser)()->isOperator();
    }
}
