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

namespace Polunich\Mihratsiia\Core\Seed\Application\Run;

use Polunich\Mihratsiia\Core\Ledger\Application\Status\FindUnmigratedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedCall;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedReport;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\Refusals;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededExtensions;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SelectedSeeds;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;

/**
 * runs what a job has left of its seeds on the installation, on the network
 * and on one site, the widest first, on each the extensions in the order
 * a migrate run takes them, and of each its seeds by name.
 * a seed the job ran once on a target is not run there again:
 * the calls of its other sites go over the installation and the network too.
 *
 * the seeds of an extension run only where its migrations are applied,
 * with those of the extensions it builds on. the lock of the network is held
 * throughout, so no migrate run changes the tables under them,
 * and that of the installation where a seed is to run there
 *
 * @internal
 */
final readonly class RunSeeds
{
    public function __construct(
        private Registry $registry,
        private Files $files,
        private Presences $presences,
        private FindUnmigratedExtensions $findUnmigratedExtensions,
        private Outcomes $outcomes,
        private Refusals $refusals,
        private RunSeed $runSeed,
        private Lock $networkLock,
        private InstallationLock $installationLock,
        private Sites $sites,
        private Networks $networks,
        private MonotonicClock $monotonicClock,
    ) {}

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LockHeldException when another process holds a lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(SeedCall $call): SeedReport
    {
        $wait = LockWait::start(
            $this->monotonicClock,
            $call->limits->lockWaitSeconds,
        );

        return $this->networkLock->take($wait->remainingSeconds())->run(
            fn(): SeedReport => $this->runAndKeepRefusals($call, $wait),
        );
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function runAndKeepRefusals(
        SeedCall $call,
        LockWait $wait,
    ): SeedReport {
        $report = $this->run($call, $wait);

        $this->refusals->replace(
            $call->jobId,
            $call->siteId,
            $report->refusals,
        );

        return $report;
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws LockHeldException when another network holds the lock
     *                           of the installation past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function run(SeedCall $call, LockWait $wait): SeedReport
    {
        $deadline = Deadline::after(
            $this->monotonicClock,
            $call->limits->timeLimitSeconds,
        );
        $extensions = $this->registry->extensions();
        $seeds      = SelectedSeeds::of(
            $call->selection,
            $extensions,
            $this->files,
        );
        $served = ServedSites::of(
            Selection::site($call->siteId),
            $this->sites,
            $this->networks,
        );

        if ([] === $seeds->available) {
            return new SeedReport(
                refusals: [...$seeds->refusals, ...$served->refusals],
            );
        }

        $walk = new SeedWalk(
            $seeds,
            UnseededExtensions::among(
                $extensions,
                ($this->findUnmigratedExtensions)($this->sites->servedId()),
            ),
            $this->presences,
            $this->outcomes,
            $this->runSeed,
            $call->jobId,
            $deadline,
        );

        $this->seedInstallation($walk, $wait);

        $walk->run($walk->visit(Target::network($this->networks->servedId())));

        foreach ($served->siteIds as $siteId) {
            $this->sites->switchTo(
                $siteId,
                static fn() => $walk->run($walk->visit(Target::site($siteId))),
            );
        }

        return $walk->report($served->refusals);
    }

    /**
     * what is left is read again under the lock: a call of the job
     * for a site of another network, given up while it still runs,
     * may have held it and run some
     *
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    private function seedInstallation(SeedWalk $walk, LockWait $wait): void
    {
        $left = $walk->visit(Target::installation());

        if ($walk->hasSeedToRun($left)) {
            $this->installationLock->runExclusively(
                static fn() => $walk->run($walk->visit($left->target)),
                $wait->remainingSeconds(),
            );
        } else {
            $walk->run($left);
        }
    }
}
