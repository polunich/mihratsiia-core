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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\RollBack;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a rollback of one migrate run on each site
 *
 * @implements Parameters<RollBackReport>
 */
final readonly class RollBackParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/rollback';

    /**
     * @param RunId|null $runId the migrate run to undo,
     *                          the latest where it is null
     * @param Limits $limits each call is served within them
     * @param bool $callsSitesAgain whether a site whose rollback stopped
     *                              at its time limit is called again,
     *                              as long as its rollbacks move the work on
     */
    public function __construct(
        public ?Filter $siteFilter = null,
        public ?RunId $runId = null,
        public Limits $limits = new Limits(),
        public bool $callsSitesAgain = true,
    ) {}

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
    ): RollBackCall {
        return new RollBackCall(
            $this->runId,
            $this->limits->narrowedTo($budget),
            $origin,
            $jobId,
        );
    }
}
