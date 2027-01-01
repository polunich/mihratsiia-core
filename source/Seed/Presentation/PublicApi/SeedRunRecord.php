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

use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecord;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;

/**
 * a run of seeds on the site of the process that asked for it:
 * the job it was and how far it came
 *
 * @api
 */
final readonly class SeedRunRecord
{
    /**
     * @param JobRecord $job its `conclusion` is an error where a seed failed
     *                       and a warning where an extension was refused.
     *                       its `state` is still `running` where the time
     *                       of the request ended before the seeds did:
     *                       `JobControl::perform()` goes on with it
     * @param list<SeedOutcomeRecord> $outcomes in the order the seeds began
     * @param list<Refusal> $refusals the extensions whose seeds were not run,
     *                                and why
     */
    public function __construct(
        public JobRecord $job,
        public array $outcomes,
        public array $refusals,
    ) {}
}
