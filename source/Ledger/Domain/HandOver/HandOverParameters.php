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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\HandOver;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * a hand-over of one extension id on one site: the process of that site
 * tells which code registers the id there, and no other site's process
 * may tell otherwise, so the job covers that site alone
 *
 * @implements Parameters<HandOverReport>
 */
final readonly class HandOverParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/hand-over';

    public Filter $siteFilter;

    public bool $callsSitesAgain;

    /**
     * @param SiteId $siteId the site whose code the id is handed over to
     * @param Limits $limits the call is served within them
     */
    public function __construct(
        public SiteId $siteId,
        public ExtensionId $extensionId,
        public Limits $limits = new Limits(),
    ) {
        $this->siteFilter      = SiteFields::withId($siteId);
        $this->callsSitesAgain = false;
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
    ): HandOverCall {
        return new HandOverCall(
            $this->extensionId,
            $this->limits->narrowedTo($budget),
            $origin,
            $jobId,
        );
    }
}
