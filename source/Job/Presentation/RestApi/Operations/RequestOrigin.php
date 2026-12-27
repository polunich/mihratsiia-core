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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations;

use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;

/**
 * @internal where the current REST API request came from:
 *           an application where an application password authenticated it,
 *           named by the password's UUID, a signed-in browser session otherwise
 */
final class RequestOrigin
{
    public static function current(): Origin
    {
        $applicationPasswordUuid = rest_get_authenticated_app_password();

        if (null === $applicationPasswordUuid) {
            return new Origin(EntryPoint::Admin, get_current_user_id());
        }

        return new Origin(
            EntryPoint::Application,
            get_current_user_id(),
            applicationPasswordUuid: $applicationPasswordUuid,
        );
    }
}
