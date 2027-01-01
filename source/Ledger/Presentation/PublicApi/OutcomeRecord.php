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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what one migration came to in a run, as the history keeps it,
 * read once, as the REST API and WP-CLI show it
 *
 * @api
 */
final readonly class OutcomeRecord
{
    /**
     * @param int $runId the run it is an outcome of
     * @param Target|null $target where the migration ran; null where the run
     *                            changed every target that recorded
     *                            the migration, as a repair
     *                            that realigns it does
     * @param int|null $targetCount how many targets the run changed
     *                              where `$target` is null;
     *                              null where it names one, and for a run
     *                              of a version of the core below 1.0.0-rc.3,
     *                              which counted none
     * @param int $durationMilliseconds how long the migration ran
     * @param Reason|null $error why the migration failed;
     *                           null where it did not fail
     * @param list<string> $messages the lines the migration logged
     */
    public function __construct(
        public int $runId,
        public MigrationId $migrationId,
        public ?Target $target,
        public ?int $targetCount,
        public Result $result,
        public int $durationMilliseconds,
        public ?Reason $error,
        public array $messages,
    ) {}
}
