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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\NetworkOverview;

/**
 * the migrations of the network at a glance, read once:
 * what the last checks of its sites found,
 * in counts of sites and as old as the checks,
 * beside the migrations of the installation and of the network in counts,
 * as they stand while it is read, whichever site registers them
 *
 * @api
 */
final readonly class NetworkOverviewRecord
{
    /**
     * @param int $siteCount every site of the network that is not blocked,
     *                       those never checked included
     * @param int $blockedSiteCount the sites wordpress blocks, archived,
     *                              spam or deleted
     *                              (`SiteRecord::$isBlocked`):
     *                              no other count holds them
     * @param int $neverCheckedSiteCount the sites no process
     *                                   of which ever checked them
     * @param int $staleSiteCount the checked sites whose check is stale,
     *                            so what it counts there may be out
     *                            of date (`StatusSummaryRecord::$isStale`)
     * @param int $outstandingSiteCount the sites with a migration
     *                                  a migrate run would apply
     * @param int $failedSiteCount the sites with a failed migration
     * @param int $invalidSiteCount the sites with an applied migration
     *                              a migrate run refuses its extension over
     * @param int $refusedSiteCount the sites with an extension or a migration
     *                              refused, which holds back a migration
     *                              of the site
     * @param int $unreachedSiteCount the sites no process
     *                                of which could be asked, not checked since
     * @param DateTimeImmutable|null $oldestCheckTime the check time of the site
     *                                                checked longest ago; null
     *                                                while no site was checked
     * @param int $networkOutstandingCount the migrations
     *                                     of the installation
     *                                     and of the network
     *                                     a migrate run would apply
     * @param int $networkFailedCount the failed migrations
     *                                of the installation and of the network
     * @param int $networkInvalidCount the applied migrations
     *                                 of the installation and of the network
     *                                 a migrate run refuses
     *                                 their extension over
     * @param int $networkRefusalCount the extensions every site
     *                                 that registers them refuses to run,
     *                                 and the migrations refused because
     *                                 one they need is not applied,
     *                                 which hold back a migration
     *                                 of the installation or of the network
     */
    public function __construct(
        public int $siteCount,
        public int $blockedSiteCount,
        public int $neverCheckedSiteCount,
        public int $staleSiteCount,
        public int $outstandingSiteCount,
        public int $failedSiteCount,
        public int $invalidSiteCount,
        public int $refusedSiteCount,
        public int $unreachedSiteCount,
        public ?DateTimeImmutable $oldestCheckTime,
        public int $networkOutstandingCount,
        public int $networkFailedCount,
        public int $networkInvalidCount,
        public int $networkRefusalCount,
    ) {}

    /**
     * @internal
     */
    public static function fromOverview(NetworkOverview $overview): self
    {
        $sites   = $overview->sites;
        $network = $overview->network;

        return new self(
            $overview->siteCount,
            $overview->blockedSiteCount,
            $overview->neverCheckedSiteCount(),
            $sites->staleSiteCount,
            $sites->outstandingSiteCount,
            $sites->failedSiteCount,
            $sites->invalidSiteCount,
            $sites->refusedSiteCount,
            $sites->unreachedSiteCount,
            $sites->oldestCheckTime,
            $network->outstandingCount,
            $network->failedCount,
            $network->invalidCount,
            $network->refusalCount,
        );
    }
}
