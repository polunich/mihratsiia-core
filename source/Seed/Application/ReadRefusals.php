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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Seed\Application;

use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\KeptRefusal;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\Refusals;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * reads the extensions whose seeds a job did not run, and why;
 * a job of another kind has none
 *
 * @internal
 */
final readonly class ReadRefusals
{
    public function __construct(
        private Jobs $jobs,
        private Refusals $refusals,
    ) {}

    /**
     * @param SiteId|null $siteId null for the refusals of every site;
     *                            a site the job did not reach has none
     * @param Query $query by the fields of `RefusalFields`
     *
     * @return Page<KeptRefusal>
     *
     * @throws NotFoundException when no job has the id
     * @throws DatabaseException
     */
    public function __invoke(
        JobId $jobId,
        ?SiteId $siteId,
        Query $query,
    ): Page {
        if (null === $this->jobs->find($jobId)) {
            throw NotFoundException::withId($jobId);
        }

        return $this->refusals->page($jobId, $siteId, $query);
    }
}
