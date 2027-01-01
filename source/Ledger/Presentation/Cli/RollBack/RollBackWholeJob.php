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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\RollBack;

use Closure;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\PrepareJobRollback;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\ReadJobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackJobParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * what `wp mihratsiia migration rollback` does with `--job`:
 * undoes on every site what the job left there and then above the sites,
 * each in a job of its own, or tells the plan that refuses it
 */
final readonly class RollBackWholeJob
{
    /**
     * @param Closure(): ReadJobRollbackPlan $readPlan
     * @param Closure(): PrepareJobRollback $prepareJob tells the next job
     *                                                  of the rollback
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $readPlan,
        private Closure $prepareJob,
        private Console $console,
        private Printer $printer,
        private ReportPrinter $reports,
        private RollbackPlanPrinter $plans,
    ) {}

    /**
     * undoes the runs of the job, or ends the command
     * where what is left of it cannot be undone whole
     */
    public function __invoke(JobId $undoneJobId, Limits $limits): void
    {
        $parameters = $this->nextParameters($undoneJobId, $limits);

        if (null === $parameters) {
            $this->tellNothingIsLeft($undoneJobId);
        }

        while (null !== $parameters) {
            // ends the command unless the job came to success
            ($this->startAndPerform)(
                $parameters,
                RollBackReport::class,
                new RollBackJobAnswerPrinter($undoneJobId, $this->reports),
            );

            $parameters = $this->nextParameters($undoneJobId, $limits);
        }
    }

    /**
     * lists what would be undone, in the order of the rollback,
     * and what refuses it, undoing nothing
     */
    public function dryRun(JobId $undoneJobId): void
    {
        $plan = $this->plan($undoneJobId);

        if ([] === $plan->plans && [] === $plan->unreachedReasons) {
            $this->tellNothingIsLeft($undoneJobId);

            return;
        }

        $this->list($plan);

        if ([] !== $plan->unreachedReasons) {
            $this->console->fail(
                sprintf(
                    '%d site(s) not reached',
                    count($plan->unreachedReasons),
                ),
            );
        }

        $this->console->success(
            sprintf(
                '%d migration(s) of job %d %s',
                array_sum(array_map(
                    static fn(RollbackPlan $one): int
                        => count($one->migrations),
                    $plan->plans,
                )),
                $undoneJobId->value,
                $plan->isRefused() ? 'held back' : 'to roll back',
            ),
        );
    }

    private function tellNothingIsLeft(JobId $undoneJobId): void
    {
        $this->console->success(
            sprintf(
                'no migration of job %d to roll back',
                $undoneJobId->value,
            ),
        );
    }

    /**
     * each plan, then the sites whose plan could not be read, and why
     */
    private function list(JobRollbackPlan $plan): void
    {
        $isRefused = $plan->isRefused();

        foreach ($plan->plans as $one) {
            $this->plans->print($one, isHeldBack: $isRefused);
        }

        $addresses = $this->addresses(array_keys($plan->unreachedReasons));

        foreach ($plan->unreachedReasons as $siteId => $reason) {
            $this->console->warning(
                sprintf(
                    '%s: %s',
                    $addresses[$siteId],
                    $this->printer->reason($reason),
                ),
            );
        }
    }

    /**
     * @param list<int> $siteIds
     *
     * @return array<int, string> by the id of the site
     */
    private function addresses(array $siteIds): array
    {
        try {
            return $this->printer->addresses(
                array_map(
                    static fn(int $siteId): SiteId => new SiteId($siteId),
                    $siteIds,
                ),
            );
        } catch (DatabaseException $exception) {
            $this->console->fail($this->printer->failure($exception));
        }
    }

    private function plan(JobId $undoneJobId): JobRollbackPlan
    {
        return $this->readOrFail(
            fn(): JobRollbackPlan => ($this->readPlan)()($undoneJobId),
        );
    }

    private function nextParameters(
        JobId $undoneJobId,
        Limits $limits,
    ): RollBackJobParameters|RollBackNetworkParameters|null {
        return $this->readOrFail(
            fn(): RollBackJobParameters|RollBackNetworkParameters|null
                => ($this->prepareJob)()($undoneJobId, $limits),
        );
    }

    /**
     * what is read, the command ended with the reason where it cannot be,
     * after the plan that holds the rollback back
     *
     * @template T
     *
     * @param Closure(): T $read
     *
     * @return T
     */
    private function readOrFail(Closure $read): mixed
    {
        try {
            return $read();
        } catch (JobRollbackRefusedException $exception) {
            if (null !== $exception->plan) {
                $this->list($exception->plan);
            }

            $this->console->fail($this->printer->failure($exception));
        } catch (DatabaseException $exception) {
            $this->console->fail($this->printer->failure($exception));
        }
    }
}
