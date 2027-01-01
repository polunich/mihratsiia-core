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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what one migration came to in a run, as the history keeps it: on one target,
 * or on none where the run changed every target that recorded the migration,
 * as a repair that realigns it
 */
final readonly class RunOutcome
{
    /**
     * @param list<string> $messages the lines the migration logged
     * @param int|null $targetCount how many targets the run changed
     *                              where the outcome names none;
     *                              null where it names one, and where a version
     *                              of the core that counted none kept it
     */
    public function __construct(
        public RunId $runId,
        public MigrationId $migrationId,
        public ?Target $target,
        public Result $result,
        public int $durationMilliseconds = 0,
        public ?Reason $error = null,
        public array $messages = [],
        public ?int $targetCount = null,
    ) {}

    /**
     * the outcome of a change of every target that recorded the migration
     *
     * @param int $targetCount how many targets it changed
     */
    public static function overTargets(
        RunId $runId,
        MigrationId $migrationId,
        Result $result,
        int $targetCount,
    ): self {
        return new self(
            $runId,
            $migrationId,
            null,
            $result,
            targetCount: $targetCount,
        );
    }

    public static function of(RunId $runId, Outcome $outcome): self
    {
        return new self(
            $runId,
            $outcome->migrationId,
            $outcome->target,
            $outcome->result,
            $outcome->durationMilliseconds,
            $outcome->error,
            $outcome->messages,
        );
    }
}
