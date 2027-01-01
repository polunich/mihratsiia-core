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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Job;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;

/**
 * what one call of a job of seeds did: an outcome per seed and target it ran,
 * its refusals, and whether seeds are left
 *
 * @internal
 */
final readonly class SeedReport
{
    /**
     * @param list<Outcome> $outcomes in the order the seeds ran,
     *                                each with the lines this call logged
     * @param list<Refusal> $refusals the extensions whose seeds were not run,
     *                                and why
     * @param bool $isComplete false when the time limit stopped the call
     *                         before every seed had run
     */
    public function __construct(
        public array $outcomes = [],
        public array $refusals = [],
        public bool $isComplete = true,
    ) {}

    public function completedCount(): int
    {
        return $this->countIn(State::Completed);
    }

    public function failedCount(): int
    {
        return $this->countIn(State::Failed);
    }

    /**
     * whether the call moved the seeds on, by one that ran to its end
     * or by a step of a batched one
     */
    public function hasProgressed(): bool
    {
        return [] !== $this->outcomes;
    }

    /**
     * an error where a seed failed, a warning where an extension was refused,
     * a success otherwise
     */
    public function conclusion(): Conclusion
    {
        return match (true) {
            $this->failedCount() > 0 => Conclusion::Error,
            [] !== $this->refusals   => Conclusion::Warning,
            default                  => Conclusion::Success,
        };
    }

    private function countIn(State $state): int
    {
        return count(
            array_filter(
                $this->outcomes,
                static fn(Outcome $outcome): bool => $state === $outcome->state,
            ),
        );
    }
}
