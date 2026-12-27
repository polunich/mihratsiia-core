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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews;

use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusCounts;

/**
 * the migrations of the network at a glance:
 * what the summaries of its sites hold,
 * in counts of sites and as old as their checks,
 * beside the migrations of the installation and of the network in counts,
 * as they stand while it is read, whichever site registers them
 *
 * @internal
 */
final readonly class NetworkOverview
{
    public function __construct(
        public SummaryOverview $sites,
        /**
         * every site of the network wordpress does not block,
         * those never checked included: the sites the other counts are of
         */
        public int $siteCount,
        /**
         * the sites wordpress blocks (`Site::isBlocked()`),
         * which no other count holds
         */
        public int $blockedSiteCount,
        /**
         * the migrations of the installation
         * and of the network in counts (`NetworkStatus`)
         */
        public StatusCounts $network,
    ) {}

    /**
     * both counts come from one query of the sites,
     * so the checked ones are among them
     */
    public function neverCheckedSiteCount(): int
    {
        return $this->siteCount - $this->sites->checkedSiteCount;
    }
}
