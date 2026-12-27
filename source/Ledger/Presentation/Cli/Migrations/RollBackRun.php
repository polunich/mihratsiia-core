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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations;

use Closure;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\WholeNumber;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia migration rollback`
 */
final readonly class RollBackRun
{
    /**
     * @param Closure(): Sites $sites
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $sites,
        private Console $console,
        private ReportPrinter $reports,
    ) {}

    /**
     * rolls back one migrate run: undoes its versioned migrations, newest first
     *
     * the next migrate run applies them again;
     * the repeatable migrations the migrate run applied stay applied. refuses
     * to start unless every migration of the migrate run can be undone,
     * its plugin or theme is loaded in this process and is the one the ledger
     * keeps its extension id for, its site loads the plugins and themes
     * of this process, and its file is unchanged
     *
     * without `<run>`, it rolls back the latest migrate run that applied
     * a versioned migration of the plugins and themes loaded in this process
     *
     * ## OPTIONS
     *
     * [<run>]
     * : the id of the migrate run, as status shows it in `run_id`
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
     * * 0: the migrate run was rolled back, there was none to roll back,
     *   or the confirmation was declined
     * * 1: a migration could not be undone, the rollback was refused,
     *   the lock is held elsewhere, the site was not reached or failed,
     *   the job was stopped, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration rollback
     *     wp mihratsiia migration rollback 12 --yes
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $runId   = null;

        if (isset($args[0])) {
            $value = WholeNumber::positive($args[0]);

            if (null === $value) {
                $this->console->fail(
                    sprintf(
                        'a migrate run is named by its run id, a whole number from 1 to %d, "%s" given',
                        PHP_INT_MAX,
                        $args[0],
                    ),
                );
            }

            $runId = new RunId($value);
        }

        $this->console->confirm(
            null === $runId
                ? 'roll back the latest migrate run?'
                : sprintf('roll back run %d?', $runId->value),
            isConfirmed: $options->isConfirmed(),
        );

        ($this->startAndPerform)(
            new RollBackParameters(
                SiteFields::withId(($this->sites)()->ownId()),
                $runId,
                new Limits($options->lockWaitSeconds()),
            ),
            RollBackReport::class,
            new RollBackAnswerPrinter($this->reports),
        );
    }
}
