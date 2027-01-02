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
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a migrate run of what is outstanding on the installation, on the network
 * and on each site
 *
 * @implements Parameters<MigrateReport>
 */
final readonly class MigrateParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/migrate';

    /**
     * @param list<ExtensionId>|null $extensions every extension a process
     *                                           of each site loads
     *                                           where it is null
     * @param Limits $limits each call is served within them
     * @param bool $callsSitesAgain whether a site whose migrate run stopped
     *                              at its time limit is called again,
     *                              as long as its runs move the work on
     * @param bool $leavesBatched whether an extension stops
     *                            before its first batched migration
     *                            (`RunScope`)
     */
    public function __construct(
        public ?Filter $siteFilter = null,
        public ?array $extensions = null,
        public Limits $limits = new Limits(),
        public bool $callsSitesAgain = true,
        public bool $leavesBatched = false,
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
    ): MigrateCall {
        return new MigrateCall(
            $this->selection($siteId),
            $this->limits->narrowedTo($budget),
            $origin,
            $jobId,
            leavesBatched: $this->leavesBatched,
        );
    }

    /**
     * where the job takes migrations as it serves the site
     */
    public function selection(SiteId $siteId): Selection
    {
        return Selection::networkAndSite($siteId)
            ->withExtensions($this->extensions);
    }

    /**
     * which of the outstanding migrations the job takes there
     *
     * @param Origin $origin that of the job
     */
    public function scope(Origin $origin): RunScope
    {
        return RunScope::of($origin, leavesBatched: $this->leavesBatched);
    }
}
