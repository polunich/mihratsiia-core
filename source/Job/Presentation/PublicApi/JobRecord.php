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
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\StopCause;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;

/**
 * a job as the history keeps it, read once:
 * what it asks of each site, where it stands,
 * what it came to and who started it, as the REST API and WP-CLI show it.
 * a module tells what it keeps of the job through a class of its own,
 * as the ledger tells what the runs of a job came to
 *
 * @api
 */
final readonly class JobRecord
{
    /**
     * @param int $networkId the network whose sites it runs over;
     *                       1 on a single site
     * @param array<string, mixed> $parameters what the job asks of each site,
     *                                         as the REST API writes it:
     *                                         its `kind`, as `<module>/<kind>`,
     *                                         and the members of the kind
     * @param array<string, mixed>|null $siteFilter the sites the job covers,
     *                                              as the REST API writes
     *                                              the filter of its sites
     *                                              list; null for every site
     *                                              that is not blocked
     * @param int $concurrency how many steps of it may be under way at a time
     * @param int $siteCount the sites its filter kept when it started
     * @param int $finishedCount the sites whose last call ended them
     * @param int $incompleteCount the sites left with work not done,
     *                             which the job does not call again
     * @param Trigger|null $trigger what made the core start it on its own;
     *                              null where an operator or code asked
     * @param int $userId who started it, 0 for no one
     * @param string|null $userName the name wordpress shows for who started it;
     *                              null for no one and for a user deleted since
     * @param Reason|null $stopReason what failed, or who holds the lock,
     *                                where the cause does not tell it all
     * @param DateTimeImmutable $activityTime when a step
     *                                        last recorded something
     */
    public function __construct(
        public int $id,
        public int $networkId,
        public array $parameters,
        public ?array $siteFilter,
        public State $state,
        public Conclusion $conclusion,
        public int $concurrency,
        public int $siteCount,
        public int $finishedCount,
        public int $completedCount,
        public int $unreachedCount,
        public int $incompleteCount,
        public EntryPoint $entryPoint,
        public ?Trigger $trigger,
        public int $userId,
        public ?string $userName,
        public ?StopCause $stopCause,
        public ?Reason $stopReason,
        public DateTimeImmutable $startTime,
        public DateTimeImmutable $activityTime,
        public ?DateTimeImmutable $finishTime,
    ) {}
}
