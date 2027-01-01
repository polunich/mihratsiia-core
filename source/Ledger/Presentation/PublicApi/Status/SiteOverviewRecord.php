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

use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SiteOverview;

/**
 * the migrations of a site at a glance, read once:
 * those of the installation, of the network and of the site in counts,
 * as they stand while a process of the site reads them.
 * what the last check of the site found, those above it left out,
 * is its summary (`StatusSummaryRecord`)
 *
 * @api
 */
final readonly class SiteOverviewRecord
{
    /**
     * @param int $outstandingCount the migrations a migrate run would apply,
     *                              the failed ones among them
     * @param int $failedCount the migrations whose last attempt failed
     * @param int $invalidCount the applied migrations a migrate run refuses
     *                          their extension over
     * @param int $refusalCount the extensions and migrations a migrate run
     *                          would refuse, which hold back a migration
     *                          of the installation, of the network
     *                          or of the site
     */
    public function __construct(
        public int $siteId,
        public int $outstandingCount,
        public int $failedCount,
        public int $invalidCount,
        public int $refusalCount,
    ) {}

    /**
     * @internal
     */
    public static function fromOverview(SiteOverview $overview): self
    {
        $counts = $overview->counts;

        return new self(
            $overview->siteId->value,
            $counts->outstandingCount,
            $counts->failedCount,
            $counts->invalidCount,
            $counts->refusalCount,
        );
    }
}
