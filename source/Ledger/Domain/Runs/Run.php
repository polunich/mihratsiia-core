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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * one run of a kind (`RunKind`) in one process, a step of a job,
 * as it was recorded: the rows of the ledger it wrote name its id,
 * and it keeps its own origin. it goes with its job, which stays
 * while a row of the ledger names the run
 */
final readonly class Run
{
    /**
     * @param NetworkId $networkId the network of its site as it began,
     *                             which the site may have left since
     * @param JobId $jobId the job it was a step of
     * @param RunId|null $undoneRunId the migrate run a rollback undid
     * @param bool|null $isComplete false where a time limit stopped a migrate
     *                              run before everything it had to was done;
     *                              null for the other kinds
     *                              and until the run finished
     * @param RunCounts|null $counts null until the run finished
     * @param list<Refusal> $refusals
     */
    public function __construct(
        public RunId $id,
        public NetworkId $networkId,
        public RunKind $kind,
        public SiteId $siteId,
        public Origin $origin,
        public JobId $jobId,
        public ?RunId $undoneRunId,
        public RunState $state,
        public ?bool $isComplete,
        public ?RunCounts $counts,
        public array $refusals,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime,
    ) {}

    /**
     * a run that has taken the lock and its own (`RunId::lockPurpose()`)
     * and begins, a step of its job
     */
    public static function begun(
        RunId $id,
        NetworkId $networkId,
        RunKind $kind,
        SiteId $siteId,
        Origin $origin,
        JobId $jobId,
        ?RunId $undoneRunId,
        DateTimeImmutable $startTime,
    ): self {
        return new self(
            $id,
            $networkId,
            $kind,
            $siteId,
            $origin,
            $jobId,
            $undoneRunId,
            RunState::Running,
            isComplete: null,
            counts: null,
            refusals: [],
            startTime: $startTime,
            finishTime: null,
        );
    }

    /**
     * @param list<Refusal> $refusals
     */
    public function finished(
        ?bool $isComplete,
        RunCounts $counts,
        array $refusals,
        DateTimeImmutable $finishTime,
    ): self {
        return new self(
            $this->id,
            $this->networkId,
            $this->kind,
            $this->siteId,
            $this->origin,
            $this->jobId,
            $this->undoneRunId,
            RunState::Finished,
            isComplete: $isComplete,
            counts: $counts,
            refusals: $refusals,
            startTime: $this->startTime,
            finishTime: $finishTime,
        );
    }

    /**
     * @param bool $isHeld whether its own lock (`RunId::lockPurpose()`)
     *                     is held now
     */
    public function seenWithLock(bool $isHeld): self
    {
        if (RunState::Running !== $this->state || $isHeld) {
            return $this;
        }

        return new self(
            $this->id,
            $this->networkId,
            $this->kind,
            $this->siteId,
            $this->origin,
            $this->jobId,
            $this->undoneRunId,
            RunState::Abandoned,
            isComplete: $this->isComplete,
            counts: $this->counts,
            refusals: $this->refusals,
            startTime: $this->startTime,
            finishTime: $this->finishTime,
        );
    }
}
