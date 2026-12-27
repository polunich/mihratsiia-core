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

use DateTimeImmutable;

/**
 * the summaries of the sites (`StatusSummary`) in counts of sites:
 * `outstandingSiteCount` counts the sites
 * whose summary holds an outstanding count above zero,
 * and so on for the failed, invalid and refusal counts;
 * `unreachedSiteCount` the sites whose summary holds an error;
 * `checkedSiteCount` the sites with a check time,
 * so the rest of the network was never checked;
 * `staleSiteCount` the checked sites whose check is stale (`StaleChecks`)
 *
 * @internal
 */
final readonly class SummaryOverview
{
    public function __construct(
        public int $outstandingSiteCount,
        public int $failedSiteCount,
        public int $invalidSiteCount,
        public int $refusedSiteCount,
        public int $unreachedSiteCount,
        public int $checkedSiteCount,
        public int $staleSiteCount,
        /**
         * the check time of the site checked longest ago,
         * null while no site was checked
         */
        public ?DateTimeImmutable $oldestCheckTime,
    ) {}
}
