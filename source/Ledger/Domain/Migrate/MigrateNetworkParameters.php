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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Migrate;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\NetworkPlan;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a migrate run of what is outstanding on the installation
 * and on the network alone, each extension on the site its plan takes it on
 *
 * @implements Parameters<MigrateReport>
 */
final readonly class MigrateNetworkParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/migrate-network';

    /**
     * the sites of the plan
     */
    public Filter $siteFilter;

    public bool $callsSitesAgain;

    /**
     * @param list<ExtensionId>|null $extensions the extensions the job
     *                                           was asked for,
     *                                           every one a site registers
     *                                           where it is null;
     *                                           the plan tells those it takes
     * @param Limits $limits each call is served within them
     */
    public function __construct(
        public NetworkPlan $plan,
        public ?array $extensions = null,
        public Limits $limits = new Limits(),
    ) {
        $this->siteFilter      = $plan->siteFilter();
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
    ): MigrateCall {
        return new MigrateCall(
            Selection::network()
                ->withExtensions($this->plan->extensionsOn($siteId)),
            $this->limits->narrowedTo($budget),
            $origin,
            $jobId,
        );
    }
}
