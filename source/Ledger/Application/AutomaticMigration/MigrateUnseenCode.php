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

namespace Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration;

use Closure;
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Step;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\LockHeldStoppage;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareAutomaticRun;
use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\SeenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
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
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * applies the migrations of the extensions that migrate automatically
 * (`Extension::withAutomaticMigration()`) on the site of this process
 * and above it, with no operator asking for it, where the site
 * has not seen to the code (`ReadUnseenCode`).
 * the run is a job of this site alone with the origin `automatic`,
 * which calls the site once, within the limits of the process.
 * the code is kept as seen before anything of it runs, so a migration
 * that kills its process is not tried by the next request
 *
 * @internal
 */
final readonly class MigrateUnseenCode
{
    public function __construct(
        private Lock $networkLock,
        private SeenCode $seenCode,
        private PrepareAutomaticRun $prepareAutomaticRun,
        private StartAndPerform $startAndPerform,
        private ClockInterface $clock,
    ) {}

    /**
     * does nothing while another process holds the lock,
     * or once another process saw to the code
     *
     * @param bool $leavesBatched as `ReadUnseenCode` took it
     * @param Closure(): Limits $limits those of this process. a wrong setting
     *                                  of them throws, so they are read
     *                                  after the code is kept as seen:
     *                                  one request fails, not every one
     *
     * @param-immediately-invoked-callable $limits
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws Explained
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    public function __invoke(
        Fingerprint $code,
        bool $leavesBatched,
        Closure $limits,
    ): void {
        try {
            $lock = $this->networkLock->take();
        } catch (LockHeldException) {
            // a later request applies what the other process leaves
            return;
        } catch (LockUnavailableException $exception) {
            // kept without the lock, or each request would meet the failure
            $this->seenCode->keep(
                $this->seenCode->storedFingerprints()->with(
                    $code,
                    $this->clock->now(),
                ),
            );

            throw $exception;
        }

        $lock->run(fn() => $this->seeTo(
            $code,
            leavesBatched: $leavesBatched,
            limits: $limits,
        ));
    }

    /**
     * @param Closure(): Limits $limits
     *
     * @param-immediately-invoked-callable $limits
     *
     * @throws InvalidExtensionException
     * @throws Explained
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function seeTo(
        Fingerprint $code,
        bool $leavesBatched,
        Closure $limits,
    ): void {
        $seen = $this->seenCode->storedFingerprints();
        $now  = $this->clock->now();

        if ($seen->has($code, $now)) {
            // this request read an older value. a cache of the site may hold
            // it, where the next ones would read it until it is replaced
            $this->seenCode->keep($seen);

            return;
        }

        $this->seenCode->keep($seen->with($code, $now));

        if ($this->migrate($limits(), leavesBatched: $leavesBatched)) {
            $this->seenCode->keep($seen);
        }
    }

    /**
     * makes the run, where it would apply anything
     *
     * @return bool whether the next request is to go on with the code:
     *              the time limit stopped the run after it applied something,
     *              or another network holds the lock of the installation.
     *              any other end, a failure too, leaves the code seen
     *
     * @throws InvalidExtensionException
     * @throws Explained
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function migrate(Limits $limits, bool $leavesBatched): bool
    {
        $origin = new Origin(EntryPoint::Automatic, trigger: Trigger::PageLoad);

        try {
            $parameters = ($this->prepareAutomaticRun)(
                $origin,
                $limits,
                leavesBatched: $leavesBatched,
            );
        } catch (LockHeldException) {
            return true;
        }

        if (null === $parameters) {
            return false;
        }

        $answer = null;
        $job    = ($this->startAndPerform)(
            $parameters,
            $origin,
            $limits,
            static function (Step $step) use (&$answer): void {
                $answer = $step->answer;
            },
        );

        // the other network took the lock since it was asked about
        if ($job->stoppage instanceof LockHeldStoppage) {
            return true;
        }

        return $answer instanceof MigrateReport
            && ! $answer->isComplete()
            && $answer->hasProgressed();
    }
}
