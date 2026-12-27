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

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * a site one job reached and what the job came to there, read once,
 * as the REST API and WP-CLI show it
 *
 * @api
 */
final readonly class JobSiteRecord
{
    /**
     * @param Conclusion|null $conclusion what the site came
     *                                    to when its last call ended;
     *                                    null while its first call runs
     * @param int $callCount how often the job called the site:
     *                       a site whose work was not done is called again,
     *                       as long as its calls move that work on
     * @param Reason|null $reason why no process of the site served the call,
     *                            why the call failed,
     *                            or why the site was left incomplete
     * @param DateTimeImmutable|null $finishTime when the last call
     *                                           of the site ended it; null
     *                                           while it is to be called again
     */
    public function __construct(
        public int $jobId,
        public int $siteId,
        public JobSiteState $state,
        public ?Conclusion $conclusion,
        public int $callCount,
        public ?Reason $reason,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime,
    ) {}
}
