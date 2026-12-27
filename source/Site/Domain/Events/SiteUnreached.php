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
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * no process of a site answered a call this process sent it,
 * for the reason given: the modules that keep what a site last found
 * keep beside it why the site was not reached
 */
final readonly class SiteUnreached implements IntegrationEvent
{
    public function __construct(
        public SiteId $siteId,
        public Reason $reason,
    ) {}
}
