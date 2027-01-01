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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * a rollback of what the migrate runs of a job applied on the installation
 * and on the network, once nothing of it is left on a site.
 * a job goes over its sites in the order of their ids, and these runs
 * are undone the latest first, whichever sites executed them:
 * so it covers one site, that of the latest run left, as far as the runs before
 * it are of the same site
 *
 * @implements Parameters<RollBackReport>
 */
final readonly class RollBackNetworkParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/rollback-network';

    public Filter $siteFilter;

    public bool $callsSitesAgain;

    /**
     * @param JobId $undoneJobId the job whose runs are undone
     * @param SiteId $siteId the site whose process undoes them
     * @param Limits $limits each call is served within them
     */
    public function __construct(
        public JobId $undoneJobId,
        public SiteId $siteId,
        public Limits $limits = new Limits(),
    ) {
        $this->siteFilter      = SiteFields::withId($siteId);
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
    ): RollBackJobCall {
        return new RollBackJobCall(
            $this->undoneJobId,
            Selection::network(),
            $this->limits->narrowedTo($budget),
            $origin,
            $jobId,
        );
    }
}
