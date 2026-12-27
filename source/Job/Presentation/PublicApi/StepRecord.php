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

namespace Polunich\Mihratsiia\Core\Job\Presentation\PublicApi;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what one step of a job came to: the job as the step left it, the site
 * it served and what is to do next
 *
 * @api
 */
final readonly class StepRecord
{
    /**
     * @param int|null $siteId the site the step served, null where none
     *                         was free to serve
     * @param Conclusion|null $siteConclusion the gravest of what the calls
     *                                        of the site came to;
     *                                        null where the step served none
     * @param bool $callsAgain whether the work on the site was not done:
     *                         a later step calls the site again
     * @param bool $hasSitesLeft whether a site of the job is still
     *                           to be served or called again
     * @param Reason|null $reason why no process of the site served the call,
     *                            why the site was left incomplete,
     *                            or why the job stopped
     */
    public function __construct(
        public JobRecord $job,
        public ?int $siteId,
        public ?JobSiteState $siteState,
        public ?Conclusion $siteConclusion,
        public bool $callsAgain,
        public bool $hasSitesLeft,
        public ?Reason $reason,
    ) {}
}
