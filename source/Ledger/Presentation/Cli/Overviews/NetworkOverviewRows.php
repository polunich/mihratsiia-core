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

use DateTimeInterface;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\NetworkOverview;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;

/**
 * the row WP-CLI prints of the overview of the network: each attribute
 * of the resource of the REST API a field named in the case of WP-CLI
 *
 * @extends Rows<NetworkOverview, null>
 */
final readonly class NetworkOverviewRows extends Rows
{
    public const array FIELDS = [
        'site_count' => 'every site of the network that is not blocked,'
            . ' those never checked included',
        'blocked_site_count' => 'the sites WordPress blocks, archived, spam'
            . ' or deleted (`is_blocked` of `wp mihratsiia site list`):'
            . ' no other count holds them',
        'never_checked_site_count' => 'the sites no process of which ever'
            . ' checked them',
        'stale_site_count' => 'the sites whose last check is stale,'
            . ' so what it counts there may be out of date;'
            . ' `is_stale` of `wp mihratsiia site list` tells which',
        'outstanding_site_count' => 'the sites whose last check found'
            . ' a migration a migrate run would apply, a failed one included',
        'failed_site_count' => 'the sites whose last check found a failed'
            . ' migration',
        'invalid_site_count' => 'the sites whose last check found an applied'
            . ' migration a migrate run refuses its extension over',
        'refused_site_count' => 'the sites whose last check found'
            . ' an extension or a migration refused, which holds back'
            . ' a migration of the site',
        'unreached_site_count' => 'the sites whose status summary holds'
            . ' an `error`: no process of theirs could be asked, and none'
            . ' checked the site since',
        'oldest_check_time' => 'the check time of the site checked longest'
            . ' ago, as `2026-01-31T12:00:00+00:00`: the counts of what'
            . ' the checks found are no older than it; empty while no site'
            . ' was checked',
        'network_outstanding_count' => 'the migrations of the installation'
            . ' and of the network a migrate run would apply, as they stand'
            . ' now, whichever site registers them, the failed ones included',
        'network_failed_count' => 'the failed migrations of the installation'
            . ' and of the network, as they stand now',
        'network_invalid_count' => 'the applied migrations'
            . ' of the installation and of the network a migrate run refuses'
            . ' their extension over, as they stand now',
        'network_refusal_count' => 'the extensions every site that registers'
            . ' them refuses to run, and the migrations refused because one'
            . ' they need is not applied, which hold back a migration'
            . ' of the installation or of the network',
    ];

    public function __construct()
    {
        parent::__construct([]);
    }

    /**
     * @param non-empty-list<NetworkOverview> $items
     *
     * @return list<array{
     *     site_count: int,
     *     blocked_site_count: int,
     *     never_checked_site_count: int,
     *     stale_site_count: int,
     *     outstanding_site_count: int,
     *     failed_site_count: int,
     *     invalid_site_count: int,
     *     refused_site_count: int,
     *     unreached_site_count: int,
     *     oldest_check_time: string|null,
     *     network_outstanding_count: int,
     *     network_failed_count: int,
     *     network_invalid_count: int,
     *     network_refusal_count: int,
     * }>
     */
    #[Override]
    protected function valuesOf(array $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $sites   = $item->sites;
            $network = $item->network;

            $rows[] = [
                'site_count'               => $item->siteCount,
                'blocked_site_count'       => $item->blockedSiteCount,
                'never_checked_site_count' => $item->neverCheckedSiteCount(),
                'stale_site_count'         => $sites->staleSiteCount,
                'outstanding_site_count'   => $sites->outstandingSiteCount,
                'failed_site_count'        => $sites->failedSiteCount,
                'invalid_site_count'       => $sites->invalidSiteCount,
                'refused_site_count'       => $sites->refusedSiteCount,
                'unreached_site_count'     => $sites->unreachedSiteCount,
                'oldest_check_time'        => $sites->oldestCheckTime?->format(
                    DateTimeInterface::ATOM,
                ),
                'network_outstanding_count' => $network->outstandingCount,
                'network_failed_count'      => $network->failedCount,
                'network_invalid_count'     => $network->invalidCount,
                'network_refusal_count'     => $network->refusalCount,
            ];
        }

        return $rows;
    }

    /**
     * the network has one overview, and no module adds a field to it
     *
     * @param NetworkOverview $item
     */
    #[Override]
    protected function key(mixed $item): null
    {
        return null;
    }
}
