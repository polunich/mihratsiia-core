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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SiteOverview;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;

/**
 * the row WP-CLI prints of the overview of a site: its id
 * and each attribute of the resource of the REST API
 * a field named in the case of WP-CLI
 *
 * @extends Rows<SiteOverview, null>
 */
final readonly class SiteOverviewRows extends Rows
{
    public const array FIELDS = [
        'site_id'           => 'the site the overview is of',
        'outstanding_count' => 'the migrations of the installation,'
            . ' of the network and of the site a migrate run of the site'
            . ' would apply, the failed ones included',
        'failed_count' => 'the failed migrations of the installation,'
            . ' of the network and of the site',
        'invalid_count' => 'the applied migrations of the installation,'
            . ' of the network and of the site a migrate run refuses'
            . ' their extension over',
        'refusal_count' => 'the extensions and migrations a migrate run'
            . ' of the site would refuse, which hold back a migration'
            . ' of the installation, of the network or of the site',
    ];

    public function __construct()
    {
        parent::__construct([]);
    }

    /**
     * @param non-empty-list<SiteOverview> $items
     *
     * @return list<array{
     *     site_id: int,
     *     outstanding_count: int,
     *     failed_count: int,
     *     invalid_count: int,
     *     refusal_count: int,
     * }>
     */
    #[Override]
    protected function valuesOf(array $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $counts = $item->counts;

            $rows[] = [
                'site_id'           => $item->siteId->value,
                'outstanding_count' => $counts->outstandingCount,
                'failed_count'      => $counts->failedCount,
                'invalid_count'     => $counts->invalidCount,
                'refusal_count'     => $counts->refusalCount,
            ];
        }

        return $rows;
    }

    /**
     * no module adds a field to the overview of a site
     *
     * @param SiteOverview $item
     */
    #[Override]
    protected function key(mixed $item): null
    {
        return null;
    }
}
