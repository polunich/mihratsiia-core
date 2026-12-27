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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what a process of a site found when it last checked the site target,
 * kept so that the network reads every site at once instead
 * of asking a process of each. the counts are as old as `checkTime`;
 * `error` tells why no process of the site could be asked the last time,
 * in no language (`Reason`), and the counts from before stay;
 * `hasSiteChanged` tells that the site runs other plugins or another theme
 * than the process of the check may have loaded
 *
 * @internal
 */
final readonly class StatusSummary
{
    /**
     * @param int|null $outstandingCount the migrations whose
     *                                   `StatusEntry::isOutstanding()` is true,
     *                                   which a migrate run would apply,
     *                                   the failed ones among them;
     *                                   null while the site was never checked
     * @param int|null $refusalCount the extensions a migrate run would refuse
     *                               that hold back a migration of the site,
     *                               as `Status::$refusals` names them
     * @param bool $hasSiteChanged whether the plugins or the theme of the site
     *                             changed since the process of the last check
     *                             began to load them, or the site moved
     *                             to another network since
     */
    public function __construct(
        public SiteId $siteId,
        public ?int $outstandingCount,
        public ?int $failedCount,
        public ?int $invalidCount,
        public ?int $refusalCount,
        public ?DateTimeImmutable $checkTime,
        public ?Reason $error = null,
        public bool $hasSiteChanged = false,
    ) {}
}
