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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the runs of a job came to, as a resource of the REST API: summed
 * over the sites of the job where it names no site, on that one site otherwise
 *
 * @internal
 */
final readonly class JobCountsResource
{
    public function __construct(
        public JobId $jobId,
        public ?SiteId $siteId,
        public RunCounts $counts,
    ) {}
}
