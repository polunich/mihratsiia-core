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
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\PlanRollback;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\MigrationOptions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\RunArgument;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia migration rollback`
 */
final readonly class RollBackRun
{
    /**
     * @param Closure(): PlanRollback $planRollback what a dry run reads
     * @param Closure(): Sites $sites
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $planRollback,
        private Closure $sites,
        private Console $console,
        private Printer $printer,
        private ReportPrinter $reports,
        private RollbackPlanPrinter $plans,
        private RunArgument $runArgument,
        private JobArgument $jobArgument,
        private RollBackWholeJob $rollBackWholeJob,
    ) {}

    /**
     * rolls back one migrate run: undoes its versioned migrations, newest first
     *
     * each is `rolled back` from then, and the next migrate run applies it
     * again; the repeatable migrations the migrate run applied stay applied.
     * refuses to start unless every migration of the migrate run can be undone,
     * its plugin or theme is loaded in this process and is the one the ledger
     * keeps its extension id for, its site loads the plugins and themes
     * of this process, and its file is unchanged
     *
     * without `<run>`, it rolls back the latest migrate run that applied
     * a versioned migration of the plugins and themes loaded in this process
     *
     * with `--job`, it rolls back every migrate run of one job:
     * on each site the job changed, in a process that loads the plugins
     * and themes of that site, and once nothing of it is left on a site,
     * on the network and on the installation.
     * it reads first what each site would undo,
     * and where one refuses or cannot be reached it undoes nothing.
     * a migration that fails to undo stops it:
     * the sites before stay rolled back,
     * and the same command goes on with what is left.
     * the job must be completed or stopped
     *
     * ## OPTIONS
     *
     * [<run>]
     * : the id of the migrate run, as status shows it in `run_id`
     *
     * [--job=<id>]
     * : the id of the job whose migrate runs to roll back, in place of `<run>`
     *
     * [--dry-run]
     * : list what would be undone or is held back, undoing nothing
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * [--yes]
     * : answer yes to the confirmation
     *
     * ## EXIT STATUS
     *
     * * 0: the migrate run or the job was rolled back,
     *   there was none to roll back, or the confirmation was declined;
     *   with `--dry-run`, every site was read, whatever it refuses
     * * 1: a migration could not be undone, the rollback was refused,
     *   the lock is held elsewhere, a site was not reached or failed,
     *   a call of the site reached the time limit of its process
     *   before it undid a migration or a step of one, the job was stopped,
     *   or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration rollback
     *     wp mihratsiia migration rollback 12 --dry-run
     *     wp mihratsiia migration rollback 12 --yes
     *     wp mihratsiia migration rollback --job=7 --dry-run
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options  = new Options($assocArgs, $this->console);
        $isDryRun = new MigrationOptions($options, $this->console)->isDryRun();
        $job      = $options->text('job');

        if (null !== $job) {
            $this->rollBackJob(
                $job,
                $args[0] ?? null,
                $options,
                isDryRun: $isDryRun,
            );

            return;
        }

        $runId = isset($args[0]) ? $this->runArgument->id($args[0]) : null;

        if ($isDryRun) {
            $this->listUndone($runId);

            return;
        }

        $this->console->confirm(
            null === $runId
                ? 'roll back the latest migrate run?'
                : sprintf('roll back run %d?', $runId->value),
            isConfirmed: $options->isConfirmed(),
        );

        ($this->startAndPerform)(
            new RollBackParameters(
                SiteFields::withId(($this->sites)()->servedId()),
                $runId,
                new Limits($options->lockWaitSeconds()),
            ),
            RollBackReport::class,
            new RollBackAnswerPrinter($this->reports),
        );
    }

    /**
     * the rollback of every migrate run of the job `--job` names:
     * a run beside it ends the command, as the job names its runs itself
     */
    private function rollBackJob(
        string $job,
        ?string $run,
        Options $options,
        bool $isDryRun,
    ): void {
        if (null !== $run) {
            $this->console->fail(
                '--job names the migrate runs itself, so it goes without a run',
            );
        }

        $jobId = $this->jobArgument->id($job);

        if ($isDryRun) {
            $this->rollBackWholeJob->dryRun($jobId);

            return;
        }

        $this->console->confirm(
            sprintf('roll back job %d?', $jobId->value),
            isConfirmed: $options->isConfirmed(),
        );

        ($this->rollBackWholeJob)(
            $jobId,
            new Limits($options->lockWaitSeconds()),
        );
    }

    /**
     * the dry run: a line for each migration the rollback would undo,
     * in its order, then its refusals, any of which holds them all back
     */
    private function listUndone(?RunId $runId): void
    {
        $plan = $this->plan($runId);

        if (null === $plan->undoneRunId) {
            $this->console->success('no migrate run to roll back');

            return;
        }

        $isRefused = [] !== $plan->refusals;

        $this->plans->print($plan, isHeldBack: $isRefused);
        $this->console->success(
            sprintf(
                '%d migration(s) of run %d %s',
                count($plan->migrations),
                $plan->undoneRunId->value,
                $isRefused ? 'held back' : 'to roll back',
            ),
        );
    }

    /**
     * a failure of the read ends the command
     */
    private function plan(?RunId $runId): RollbackPlan
    {
        try {
            return ($this->planRollback)()($runId);
        } catch (
            InvalidExtensionException
            |ListenerFailedException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }
    }
}
