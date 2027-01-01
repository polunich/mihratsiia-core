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

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\FetchNetworkMigrationsHandler;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\FetchNetworkStatusListHandler;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\MigrationTypes;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NetworkPaths;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\InvalidExtensionMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\ApiBuilder;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Handler;

/**
 * @internal the route of the overview of the network and those below it,
 *           which read what stands on the network in the request that asks
 */
final class NetworkRoutes
{
    private function __construct() {}

    /**
     * the route of the overview of the network,
     * which answers with the one resource of its type,
     * and those of the migrations above the sites, of their refusals
     * and of what a run of them would apply below it
     *
     * @param Implementation $permission the operator alone
     * @param Closure(): ReadNetworkOverview $readNetworkOverview
     * @param Closure(): ReadNetworkStatus $readNetworkStatus
     */
    public static function add(
        ApiBuilder $restApi,
        Implementation $permission,
        Closure $readNetworkOverview,
        Closure $readNetworkStatus,
    ): void {
        $refusals = static fn(Status $status): array => $status->refusals;
        $planned  = static fn(Status $status): array => $status->plannedEntries();

        self::readOfNetwork(
            $restApi,
            $permission,
            NetworkPaths::OVERVIEW,
            static fn(): FetchNetworkOverviewHandler
                => new FetchNetworkOverviewHandler($readNetworkOverview),
        )
            ->name('fetchMigrationNetworkOverview')
            ->responds(ResponseShape::resource(OverviewTypes::NETWORK))
            ->description(
                'reads the overview of the network: the sites from the'
                    . ' tables of the core, and the migrations'
                    . ' of the installation and of the network'
                    . ' in this request, keeping nothing',
            );
        self::readOfNetwork(
            $restApi,
            $permission,
            NetworkPaths::MIGRATIONS,
            static fn(): FetchNetworkMigrationsHandler
                => new FetchNetworkMigrationsHandler($readNetworkStatus),
        )
            ->name('fetchNetworkMigrations')
            ->responds(ResponseShape::page('migrations'))
            ->defaultSort(MigrationTypes::DEFAULT_ORDER)
            ->description(
                'reads the migrations of the installation'
                    . ' and of the network, whichever site registers'
                    . ' them, each once with the site that does'
                    . ' (`registeringSite`), from the tables of the core'
                    . ' and the files of the extensions: no other site is'
                    . ' asked, so what a site registers is what its last check'
                    . ' kept; an extension every site refuses is left out'
                    . ' where it cannot be read',
            );
        self::readOfNetwork(
            $restApi,
            $permission,
            NetworkPaths::REFUSALS,
            static fn(): FetchNetworkStatusListHandler
                => new FetchNetworkStatusListHandler($readNetworkStatus, $refusals),
        )
            ->name('fetchNetworkMigrationRefusals')
            ->queryParameter(
                NamedExtensions::NAME,
                NamedExtensions::queryCodec(),
            )
            ->responds(ResponseShape::page('migrationRefusals'))
            ->description(
                'reads the extensions every site that registers them refuses'
                    . ' to run, and the migrations whose needed one is not'
                    . ' applied, each of which holds back a migration'
                    . ' of the installation or of the network',
            );
        self::readOfNetwork(
            $restApi,
            $permission,
            NetworkPaths::PLANNED,
            static fn(): FetchNetworkStatusListHandler
                => new FetchNetworkStatusListHandler($readNetworkStatus, $planned),
        )
            ->name('fetchNetworkPlannedMigrations')
            ->queryParameter(
                NamedExtensions::NAME,
                NamedExtensions::queryCodec(),
            )
            ->responds(ResponseShape::page('plannedMigrations'))
            ->description(
                'reads the migrations a migrate run of the installation'
                    . ' and of the network alone would apply, in its order,'
                    . ' on the sites it would go through',
            );
    }

    /**
     * a route that reads what stands on the network in the request
     * that asks, with the errors of that read
     *
     * @param Closure(): Handler $handler
     */
    private static function readOfNetwork(
        ApiBuilder $restApi,
        Implementation $permission,
        string $path,
        Closure $handler,
    ): Endpoint {
        return $restApi->get($path, Implementation::factory($handler))
            ->permission($permission)
            ->errorResponse(
                InvalidExtensionMapper::STATUS,
                sprintf(
                    InvalidExtensionMapper::DESCRIPTION,
                    InvalidExtensionMapper::CODE,
                ),
            )
            ->tag(OverviewTypes::NETWORK);
    }
}
