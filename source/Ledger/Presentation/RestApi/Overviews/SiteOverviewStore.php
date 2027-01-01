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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SiteOverview;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoadRequest;

/**
 * the overview of a site, which the relationship `migrationOverview`
 * points at, read by a process of the site: the relationship is read
 * below one site and is not included, so a request asks one process
 *
 * @internal
 *
 * @implements RelatedLoader<SiteOverview>
 */
final readonly class SiteOverviewStore implements RelatedLoader
{
    public function __construct(
        private ReadSiteOverview $readSiteOverview,
    ) {}

    /**
     * the site is loaded before, so its id is one
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     * @throws UnreachedException
     */
    #[Override]
    public function loadRelated(RelatedLoadRequest $request): array
    {
        $overviews = [];

        foreach ($request->parentIds as $siteId) {
            $overviews[] = [
                ($this->readSiteOverview)(new SiteId((int) $siteId)),
            ];
        }

        return $overviews;
    }
}
