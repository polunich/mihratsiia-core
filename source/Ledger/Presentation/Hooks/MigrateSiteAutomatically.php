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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks;

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareAutomaticRun;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;

/**
 * applies the migrations of the extensions that migrate automatically
 * (`Extension::withAutomaticMigration()`) on this process's own site
 * and above it, with no operator asking for it (`PrepareAutomaticRun`).
 * the run is a job of the one site with the origin `automatic`, performed
 * within the limits of the process, which calls the site once
 */
final readonly class MigrateSiteAutomatically
{
    /**
     * @param Closure(): Lock $networkLock
     * @param Closure(): PrepareAutomaticRun $prepareAutomaticRun
     * @param Closure(): StartAndPerform $startAndPerform
     * @param Closure(): Limits $limits the limits of this process
     */
    public function __construct(
        private Closure $networkLock,
        private Closure $prepareAutomaticRun,
        private Closure $startAndPerform,
        private Closure $limits,
    ) {}

    /**
     * takes the lock before anything is prepared:
     * a run started while another process holds it would fail,
     * and its job would stay in the history
     *
     * @return MigrateReport|null what the run came to; null where there was
     *                            nothing to apply, another process held
     *                            the lock, or the run could not be made,
     *                            as its job tells
     *
     * @throws Explained
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    public function __invoke(): ?MigrateReport
    {
        try {
            $lock = ($this->networkLock)()->take();
        } catch (LockHeldException) {
            // the next event applies what the other process leaves
            return null;
        }

        return $lock->run(fn(): ?MigrateReport => $this->migrate());
    }

    /**
     * @throws Explained
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function migrate(): ?MigrateReport
    {
        $limits     = ($this->limits)();
        $parameters = ($this->prepareAutomaticRun)()($limits);

        if (null === $parameters) {
            return null;
        }

        $answer = null;

        ($this->startAndPerform)()(
            $parameters,
            new Origin(EntryPoint::Automatic, trigger: Trigger::Check),
            $limits,
            static function (Step $step) use (&$answer): void {
                $answer = $step->answer;
            },
        );

        return $answer instanceof MigrateReport ? $answer : null;
    }
}
