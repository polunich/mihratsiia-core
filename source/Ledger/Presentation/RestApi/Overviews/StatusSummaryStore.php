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
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\ToldSummary;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoadRequest;

/**
 * the summary of each site of a page,
 * which the relationship `migrationStatusSummary` points at,
 * read for every site of the page at once, with whether its check
 * is stale: none for a site never checked
 *
 * @internal
 *
 * @implements RelatedLoader<ToldSummary>
 */
final readonly class StatusSummaryStore implements RelatedLoader
{
    public function __construct(
        private ReadStatusSummaries $readSummaries,
    ) {}

    /**
     * @throws DatabaseException
     */
    #[Override]
    public function loadRelated(RelatedLoadRequest $request): array
    {
        $values = array_map('intval', $request->parentIds);
        $loaded = ($this->readSummaries)(
            array_map(
                static fn(int $value): SiteId => new SiteId($value),
                $values,
            ),
        );

        return array_map(
            static fn(int $value): array => self::relatedOf($value, $loaded),
            $values,
        );
    }

    /**
     * the summary of a site as what is related to it:
     * a list of the one summary, empty where the site has none
     *
     * @param array<int, ToldSummary> $loaded by the value of the site id
     *
     * @return list<ToldSummary>
     */
    private static function relatedOf(int $siteId, array $loaded): array
    {
        if (isset($loaded[$siteId])) {
            return [$loaded[$siteId]];
        }

        return [];
    }
}
