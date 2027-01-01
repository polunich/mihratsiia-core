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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\KeptOutcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what one seed came to on one target in a job, over every call of the job,
 * read once, as the REST API and WP-CLI show it
 *
 * @api
 */
final readonly class SeedOutcomeRecord
{
    /**
     * @param int $id grows in the order the seeds began
     * @param Target $target what the seed filled
     * @param DateTimeImmutable $startTime when the job first ran the seed
     * @param DateTimeImmutable|null $finishTime when the seed completed
     *                                           or failed; null before
     * @param Reason|null $error why the seed failed; null where it did not
     * @param list<string> $messages the lines the seed logged
     */
    public function __construct(
        public int $id,
        public int $jobId,
        public SeedId $seedId,
        public Target $target,
        public State $state,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime,
        public ?Reason $error,
        public array $messages,
    ) {}

    /**
     * @internal
     */
    public static function fromKept(KeptOutcome $kept): self
    {
        $outcome = $kept->outcome;

        return new self(
            $kept->id,
            $kept->jobId->value,
            $outcome->seedId,
            $outcome->target,
            $outcome->state,
            $outcome->startTime,
            $outcome->finishTime,
            $outcome->error,
            $outcome->messages,
        );
    }
}
