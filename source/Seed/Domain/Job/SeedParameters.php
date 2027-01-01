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

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Seed\Domain\Area;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a run of the seeds selected on the installation, on the network
 * and on each site. a site is called again as long as its calls
 * move the seeds on: another job would run every seed from its start
 *
 * @implements Parameters<SeedReport>
 */
final readonly class SeedParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/run';

    public bool $callsSitesAgain;

    /**
     * @param Limits $limits each call is served within them
     */
    public function __construct(
        public ?Filter $siteFilter = null,
        public SeedSelection $selection = new SeedSelection(),
        public Limits $limits = new Limits(),
    ) {
        $this->callsSitesAgain = true;
    }

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function call(
        SiteId $siteId,
        Origin $origin,
        JobId $jobId,
        Limits $budget,
    ): SeedCall {
        return new SeedCall(
            $siteId,
            $this->selection,
            $this->limits->narrowedTo($budget),
            $jobId,
        );
    }
}
