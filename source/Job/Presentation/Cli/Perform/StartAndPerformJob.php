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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform;

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the job of a command, started and performed in this process to its end
 * and recorded in the history with the origin `cli`.
 * each step prints what its site's process answered, or why none did,
 * and, where the job covers more than the site of the command,
 * which site it was;
 * the command ends as the job came to (`JobEndPrinter`). a failure
 * of the tables, of the lock or of a listener of the core's actions,
 * or one the work of the job's kind explains, ends the command at once,
 * and the job it stopped keeps the reason;
 * so do parameters past what a job keeps, before any job is recorded
 */
final readonly class StartAndPerformJob
{
    /**
     * @param Closure(): StartAndPerform $startAndPerform
     * @param Closure(): Sites $sites
     */
    public function __construct(
        private Closure $startAndPerform,
        private Closure $sites,
        private JobEndPrinter $end,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * @template A of object
     *
     * @param Parameters<A> $parameters
     * @param class-string<A> $answerClass what a site's process answers a job
     *                                     of the kind
     * @param AnswerPrinter<A> $answerPrinter prints such an answer,
     *                                        and tells what the job came to
     */
    public function __invoke(
        Parameters $parameters,
        string $answerClass,
        AnswerPrinter $answerPrinter,
    ): void {
        $announced = null;

        try {
            $job = ($this->startAndPerform)()(
                $parameters,
                Options::origin(),
                Limits::unbounded(),
                function (Step $step) use (
                    $answerClass,
                    $answerPrinter,
                    &$announced,
                ): void {
                    $announced = $this->printStep(
                        $step,
                        $answerClass,
                        $answerPrinter,
                        $announced,
                    );
                },
            );
        } catch (
            LockUnavailableException
            |DatabaseException
            |ListenerFailedException
            |Explained $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->end->print($job, $answerPrinter->summary($job));
    }

    /**
     * prints what the process of the step's site answered,
     * and why none did or why the site was left incomplete,
     * after the address of the site where the job covers more than the site
     * of the command and the site is not the one announced last
     *
     * @template A of object
     *
     * @param class-string<A> $answerClass
     * @param AnswerPrinter<A> $answerPrinter
     * @param SiteId|null $announced the site announced last
     *
     * @return SiteId|null the site announced last once the step is printed
     *
     * @throws DatabaseException
     */
    private function printStep(
        Step $step,
        string $answerClass,
        AnswerPrinter $answerPrinter,
        ?SiteId $announced,
    ): ?SiteId {
        if (null === $step->siteId) {
            return $announced;
        }

        if (
            true !== $announced?->equals($step->siteId)
            && $this->coversOtherSites($step->job, $step->siteId)
        ) {
            $announced = $step->siteId;

            $this->console->log(
                sprintf('-- site %s', $this->printer->address($step->siteId)),
            );
        }

        if ($step->answer instanceof $answerClass) {
            $answerPrinter->print($step->answer);
        }

        if (null !== $step->reason) {
            $this->console->warning($this->printer->reason($step->reason));
        }

        return $announced;
    }

    /**
     * whether the job covers more than the site of the command
     *
     * @param SiteId $servedId one site the job covers
     */
    private function coversOtherSites(Job $job, SiteId $servedId): bool
    {
        return $job->siteCount > 1
            || ! $servedId->equals(($this->sites)()->ownId());
    }
}
