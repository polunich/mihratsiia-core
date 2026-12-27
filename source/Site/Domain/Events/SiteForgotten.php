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

namespace Polunich\Mihratsiia\Core\Site\Domain\Events;

use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEvent;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a site of the installation was deleted, and the core forgets it:
 * every module that keeps rows of the site removes them,
 * waiting for the lock no longer than the limits of the process allow
 */
final readonly class SiteForgotten implements IntegrationEvent
{
    public function __construct(
        public SiteId $siteId,
        public Limits $limits,
    ) {}
}
