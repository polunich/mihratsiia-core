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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries;

use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\ToldSummary;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * what each site found when it last checked itself,
 * with whether that check is stale as the reader asks (`ToldSummary`).
 * the stale ones are asked of the directory of sites
 * by the field a query of sites filters by (`StatusSummaryFields::isStale()`),
 * so what a summary tells and what a filter keeps never disagree
 *
 * @internal
 */
final readonly class ReadStatusSummaries
{
    public function __construct(
        private StatusSummaries $summaries,
        private SiteDirectory $directory,
    ) {}

    /**
     * @param list<SiteId>|null $siteIds the sites, every one where null
     *
     * @return array<int, ToldSummary> by the value of the site id; a site
     *                                 that never recorded a summary has none
     *
     * @throws DatabaseException
     */
    public function __invoke(?array $siteIds = null): array
    {
        $summaries = null === $siteIds
            ? $this->summaries->all()
            : $this->summaries->load($siteIds);
        $checked = array_keys(
            array_filter(
                $summaries,
                static fn(StatusSummary $summary): bool
                    => null !== $summary->checkTime,
            ),
        );
        $stale = [];

        if ([] !== $checked) {
            $stale = $this->staleSites(null === $siteIds ? null : $checked);
        }

        $told = [];

        foreach ($summaries as $id => $summary) {
            $told[$id] = new ToldSummary(
                $summary,
                isStale: null === $summary->checkTime ? null : isset($stale[$id]),
            );
        }

        return $told;
    }

    /**
     * the sites whose check is stale
     *
     * @param list<int>|null $among the value of the id of each site asked
     *                              of, null for every site
     *
     * @return array<int, true> by the value of the site id
     *
     * @throws DatabaseException
     */
    private function staleSites(?array $among): array
    {
        $conditions = [
            Filter::where(
                StatusSummaryFields::isStale(),
                Comparison::Equal,
                true,
            ),
        ];

        if (null !== $among) {
            $conditions[] = Filter::where(
                SiteFields::id(),
                Comparison::In,
                $among,
            );
        }

        $filter = Filter::allOf(...$conditions);
        $stale  = [];

        foreach ($this->directory->find(new Query($filter))->items as $site) {
            $stale[$site->id->value] = true;
        }

        return $stale;
    }
}
