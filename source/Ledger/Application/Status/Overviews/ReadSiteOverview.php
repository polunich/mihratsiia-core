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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews;

use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SiteOverview;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * reads the migrations of a site at a glance (`SiteOverview`):
 * the counts of the status a process of the site reads (`GatherStatus`),
 * which no check has to come before. it records nothing and starts nothing
 *
 * @internal
 */
final readonly class ReadSiteOverview
{
    public function __construct(
        private GatherStatus $gatherStatus,
    ) {}

    /**
     * @throws InvalidExtensionException when the code of the site registers
     *                                   an extension wrongly, or extensions
     *                                   run after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     * @throws UnreachedException when the network has no site of the id,
     *                            or no process of the site answered
     */
    public function __invoke(SiteId $siteId): SiteOverview
    {
        return new SiteOverview(
            $siteId,
            $this->gatherStatus->ofSite($siteId)->counts(),
        );
    }
}
