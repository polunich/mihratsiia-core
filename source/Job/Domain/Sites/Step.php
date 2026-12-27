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

namespace Polunich\Mihratsiia\Core\Job\Domain\Sites;

use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what one step of a job came to: the site it served,
 * where the site stands and what it came to, whether to call it again,
 * what the site's process answered or why none did,
 * and the job as the step left it
 */
final readonly class Step
{
    /**
     * @param SiteId|null $siteId null where the step had no site to serve
     * @param bool $hasSitesLeft whether a site of the job
     *                           is still to be served or called again
     * @param object|null $answer what the site's process answered the call
     *                            of the job's kind, null where none answered
     */
    public function __construct(
        public Job $job,
        public bool $hasSitesLeft,
        public ?SiteId $siteId = null,
        public ?JobSiteState $siteState = null,
        public ?Conclusion $siteConclusion = null,
        public ?object $answer = null,
        public ?Reason $reason = null,
    ) {}

    /**
     * whether a later step calls the site again: its work was not done
     */
    public function callsAgain(): bool
    {
        return JobSiteState::Running === $this->siteState;
    }
}
