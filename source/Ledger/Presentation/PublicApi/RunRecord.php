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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;

/**
 * a run as the history keeps it, read once: what it did to the ledger,
 * where it ran, the job it was a step of, who asked, where it stands
 * and what it came to, as the REST API and WP-CLI show it
 *
 * @api
 */
final readonly class RunRecord
{
    /**
     * @param int $networkId the network of the site as the run began;
     *                       1 on a single site
     * @param int $siteId the site whose process executed it
     * @param int $jobId the job it was a step of
     * @param int|null $undoneRunId the migrate run a rollback undid;
     *                              null for a run of every other kind
     * @param Trigger|null $trigger what made the core run on its own;
     *                              null where an operator or code asked
     * @param int $userId who asked, 0 for no one
     * @param string|null $userName the name wordpress shows for who asked;
     *                              null for no one and for a user deleted since
     * @param Conclusion|null $conclusion an error where a migration failed,
     *                                    a warning where the run refused
     *                                    an extension or a migration,
     *                                    a success otherwise; null for a run
     *                                    that did not finish,
     *                                    as the three counts are
     * @param int|null $changedCount what the run changed
     * @param int|null $failedCount the migrations that failed,
     *                              or whose undoing did
     * @param int|null $refusalCount the extensions and migrations it refused
     * @param bool|null $isComplete false where a time limit stopped a migrate
     *                              run before everything it had to was done;
     *                              null for a run of every other kind
     *                              and for one that did not finish
     * @param list<Refusal> $refusals the extensions and migrations it refused,
     *                                each with the kinds of target it kept
     *                                a migration from being applied on
     *                                (`Refusal::$targetKinds`)
     * @param DateTimeImmutable|null $finishTime when it finished;
     *                                           null while it runs,
     *                                           and where it was abandoned
     */
    public function __construct(
        public int $id,
        public RunKind $kind,
        public int $networkId,
        public int $siteId,
        public int $jobId,
        public ?int $undoneRunId,
        public EntryPoint $entryPoint,
        public ?Trigger $trigger,
        public int $userId,
        public ?string $userName,
        public RunState $state,
        public ?Conclusion $conclusion,
        public ?int $changedCount,
        public ?int $failedCount,
        public ?int $refusalCount,
        public ?bool $isComplete,
        public array $refusals,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime,
    ) {}
}
