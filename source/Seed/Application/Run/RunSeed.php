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

namespace Polunich\Mihratsiia\Core\Seed\Application\Run;

use Generator;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallAtTarget;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\TakeSteps;
use Polunich\Mihratsiia\Core\Migration\Domain\CursorTooLongException;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Batched;
use Polunich\Mihratsiia\Core\Seed\Domain\Context;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcomes;
use Polunich\Mihratsiia\Core\Seed\Domain\Seed;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * runs one seed on one target for a job, or goes on with one
 * an earlier call of the job left unfinished, and keeps its outcome
 *
 * @internal
 */
final readonly class RunSeed
{
    public function __construct(
        private Outcomes $outcomes,
        private CallAtTarget $callAtTarget,
        private TakeSteps $takeSteps,
        private ClockInterface $clock,
    ) {}

    /**
     * a failure of the tables of the core ends the call:
     * nothing after it could be recorded truthfully
     *
     * @param Outcome|null $left the outcome an earlier call of the job left,
     *                           null where the job did not run the seed yet
     * @param Deadline $deadline past which a batched seed
     *                           is paused after its step
     *
     * @return Outcome with the lines of this call alone;
     *                 the job keeps those of every call
     *
     * @throws DatabaseException
     */
    public function __invoke(
        SeedFile $file,
        Target $target,
        ?Outcome $left,
        JobId $jobId,
        Deadline $deadline,
    ): Outcome {
        $context = new Context($target);
        $cursor  = null;

        if (null === $left) {
            $outcome = Outcome::begun(
                $file->id(),
                $target,
                $this->clock->now(),
            );

            $this->outcomes->add($jobId, $outcome);
        } else {
            $outcome = $left->takenOn();
            $cursor  = $this->outcomes->cursor($jobId, $file->id(), $target);

            $this->outcomes->change($jobId, $outcome, $cursor);
        }

        try {
            $cursors = $this->call($file->seed(), $context, $cursor, $deadline);

            // each cursor is kept as its step ends,
            // so a call that dies after it loses none of the steps
            foreach ($cursors as $cursor) {
                $this->outcomes->change($jobId, $outcome, $cursor);
            }

            if (! $cursors->getReturn()) {
                $paused = $outcome->paused($context->messages());

                $this->outcomes->change($jobId, $paused, $cursor);

                return $paused->withMessages($context->messages());
            }

            $ended = $outcome->completed(
                $context->messages(),
                $this->clock->now(),
            );
        } catch (DatabaseException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $ended = $outcome->failed(
                $context->messages(),
                $this->clock->now(),
                self::reason($exception),
            );
        }

        $this->outcomes->change($jobId, $ended, null);

        return $ended->withMessages($context->messages());
    }

    /**
     * runs `run()`, or the steps of a batched one from the cursor on
     *
     * @return Generator<int, string, mixed, bool> the cursor of each step
     *                                             as it ends;
     *                                             then false where the deadline
     *                                             passed after a step
     *                                             that was not the last
     *
     * @throws CursorTooLongException where a step leaves a cursor
     *                                longer than one is kept
     * @throws QueryFailedException where a query of the seed failed
     */
    private function call(
        Seed|Batched $seed,
        Context $context,
        ?string $cursor,
        Deadline $deadline,
    ): Generator {
        if (! $seed instanceof Batched) {
            ($this->callAtTarget)(
                $context->target,
                static fn() => $seed->run($context),
            );

            return true;
        }

        return yield from ($this->takeSteps)(
            $context->target,
            static fn(?string $cursor): ?string
                => $seed->step($context, $cursor),
            $cursor,
            $deadline,
        );
    }

    /**
     * the reason of a seed file refused, the text of any other failure
     */
    private static function reason(Throwable $exception): Reason
    {
        return $exception instanceof InvalidSeedFileException
            ? $exception->reason
            : Reason::failure(ErrorDescription::of($exception));
    }
}
