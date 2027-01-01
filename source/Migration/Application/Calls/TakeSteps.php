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

namespace Polunich\Mihratsiia\Core\Migration\Application\Calls;

use Closure;
use Generator;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\CursorTooLongException;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;

/**
 * takes the steps of a batched migration or seed
 * until it is done or its time is over
 *
 * @internal
 */
final readonly class TakeSteps
{
    public function __construct(
        private CallAtTarget $callAtTarget,
    ) {}

    /**
     * yields the cursor each step returns, which the caller stores
     * before the next step runs.
     * the deadline is checked after a step, so a call takes at least one
     *
     * @param Closure(?string): ?string $step takes the cursor the step
     *                                        before left, null for the first,
     *                                        and gives its own,
     *                                        null once all is done
     *
     * @return Generator<int, string, mixed, bool> true once the work is done,
     *                                             false where the deadline
     *                                             passed after a step
     *
     * @throws CursorTooLongException where a step leaves a cursor longer
     *                                than `Batched::MAXIMUM_CURSOR_BYTES`
     * @throws QueryFailedException where a query of a step failed
     */
    public function __invoke(
        Target $target,
        Closure $step,
        ?string $cursor,
        Deadline $deadline,
    ): Generator {
        do {
            $cursor = ($this->callAtTarget)(
                $target,
                static fn(): ?string => $step($cursor),
            );

            if (null === $cursor) {
                return true;
            }

            if (strlen($cursor) > Batched::MAXIMUM_CURSOR_BYTES) {
                throw CursorTooLongException::ofLength(
                    strlen($cursor),
                    Batched::MAXIMUM_CURSOR_BYTES,
                );
            }

            yield $cursor;
        } while (! $deadline->hasPassed());

        return false;
    }
}
