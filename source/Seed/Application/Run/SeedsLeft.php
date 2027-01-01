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

use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\Outcome;

/**
 * what a job has left to run on one target
 *
 * @internal
 */
final readonly class SeedsLeft
{
    /**
     * @param array<array-key, non-empty-list<SeedFile>> $files by extension
     *                                                          id, in run order
     * @param array<string, Outcome> $outcomes what the seeds of the target
     *                                         came to in the job so far,
     *                                         by the label of the seed
     */
    public function __construct(
        public Target $target,
        public array $files,
        private array $outcomes,
    ) {}

    /**
     * what the seed was left with, null where the job did not run it yet
     */
    public function outcome(SeedFile $file): ?Outcome
    {
        return $this->outcomes[$file->id()->label()] ?? null;
    }
}
