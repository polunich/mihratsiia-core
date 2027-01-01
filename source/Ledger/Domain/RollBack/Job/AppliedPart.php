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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the versioned migrations one migrate run of a job applied, applied still,
 * on one site, or on the targets above the sites
 */
final readonly class AppliedPart
{
    /**
     * @param SiteId $executingSiteId the site whose process executed the run
     * @param SiteId|null $changedSiteId the site they are applied on,
     *                                   null for the targets above the sites
     */
    public function __construct(
        public RunId $runId,
        public SiteId $executingSiteId,
        public ?SiteId $changedSiteId,
    ) {}

    /**
     * the targets of the part
     */
    public function selection(): Selection
    {
        return null === $this->changedSiteId
            ? Selection::network()
            : Selection::site($this->changedSiteId);
    }

    /**
     * the site whose process loads the code of the migrations:
     * the one they are applied on, or, above the sites, the one that applied
     * them. null where the network has it no more
     */
    public function siteId(Networks $networks): ?SiteId
    {
        $siteId = $this->changedSiteId ?? $this->executingSiteId;

        return $networks->servesNetworkOf($siteId) ? $siteId : null;
    }
}
