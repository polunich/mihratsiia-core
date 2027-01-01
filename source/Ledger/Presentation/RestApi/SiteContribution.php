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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Summaries\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\MigrationTypes;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews\OverviewTypes;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews\SiteOverviewStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews\StatusSummaryStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\RunStore;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\SiteRead;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Relationship;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;

/**
 * @internal what the ledger adds to the type `sites`, which the module
 *           of the sites declares
 */
final class SiteContribution
{
    private const string STATUS_SUMMARY_DESCRIPTION
        = 'what a process of the site found when it last checked it,'
        . ' null while it was never checked:'
        . ' its fields filter and sort the sites, as'
        . ' `filter[migrationStatusSummary][outstandingCount][@gt]=0`'
        . ' and `sort=-migrationStatusSummary.outstandingCount`;'
        . ' a site never checked has null in each, so'
        . ' `filter[migrationStatusSummary][checkTime][@null]=true` keeps it';

    private function __construct() {}

    /**
     * what the ledger reads below a site, the relationships it contributes
     * to the type `sites`
     *
     * @return list<Relationship>
     */
    public static function relationships(): array
    {
        return [
            ToOne::make(StatusSummaryFields::PATH, 'migrationStatusSummaries')
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->description(self::STATUS_SUMMARY_DESCRIPTION),
            SiteRead::of(
                ToOne::make(
                    OverviewTypes::RELATIONSHIP,
                    OverviewTypes::SITE,
                ),
            )
                ->notSortable()
                ->description(
                    'the migrations of the installation, of the network'
                        . ' and of the site in counts, as a process of that'
                        . ' site reads them at the request, where'
                        . ' `migrationStatusSummary` tells what the last'
                        . ' check of the site kept',
                ),
            SiteRead::of(ToMany::make('migrations', 'migrations'))
                ->defaultSort(MigrationTypes::DEFAULT_ORDER)
                ->description(
                    'the migrations of the installation, of the network'
                        . ' and of the site, as a process of that site sees'
                        . ' them: a site that loads other code than this'
                        . ' request is read by a loopback request to it;'
                        . ' an extension refused over its files, its owner or'
                        . ' its baseline is left out,'
                        . ' and `migrationRefusals` tells why',
                ),
            SiteRead::of(
                ToMany::make('migrationRefusals', 'migrationRefusals'),
            )
                ->queryParameter(
                    OperationKind::FetchRelated,
                    NamedExtensions::NAME,
                    NamedExtensions::queryCodec(),
                )
                ->description(
                    'the extensions and the migrations a migrate run'
                        . ' of the site would refuse',
                ),
            SiteRead::of(
                ToMany::make('plannedMigrations', 'plannedMigrations'),
            )
                ->queryParameter(
                    OperationKind::FetchRelated,
                    NamedExtensions::NAME,
                    NamedExtensions::queryCodec(),
                )
                ->description(
                    'the migrations a migrate run of the site would apply,'
                        . ' in its order',
                ),
            SiteRead::of(
                ToMany::make('rollbackMigrations', 'rollbackMigrations'),
            )
                ->description(
                    'the migrations a rollback on the site would undo where'
                        . ' it names no run, in its order: those of the latest'
                        . ' migrate run that applied a versioned migration'
                        . ' of an extension the site registers',
                ),
            SiteRead::of(
                ToMany::make('rollbackRefusals', 'rollbackRefusals'),
            )
                ->description(
                    'why a rollback on the site would undo nothing where'
                        . ' it names no run',
                ),
            ToMany::make('migrationRuns', 'migrationRuns')
                ->only(OperationKind::FetchRelated)
                ->notIncludable()
                ->notFilterable()
                ->defaultSort('-id')
                ->description(
                    'the runs a process of the site executed,'
                        . ' the newest first',
                ),
        ];
    }

    /**
     * what loads the records of the relationships the ledger contributes
     * to the type `sites` that need a loader, by the name of each
     *
     * @param Closure(): ReadStatusSummaries $readStatusSummaries
     * @param Closure(): ReadSiteOverview $readSiteOverview
     *
     * @return array<string, Closure(): RelatedLoader<covariant object>>
     */
    public static function relatedLoaders(
        Closure $readStatusSummaries,
        Closure $readSiteOverview,
    ): array {
        return [
            StatusSummaryFields::PATH => static fn(): StatusSummaryStore
                => new StatusSummaryStore($readStatusSummaries()),
            OverviewTypes::RELATIONSHIP => static fn(): SiteOverviewStore
                => new SiteOverviewStore($readSiteOverview()),
        ];
    }

    /**
     * the runs the relationship `migrationRuns` of a site points at:
     * those a process of the site executed (`RunStore`)
     *
     * @return array<string, array<string, Closure(string): RunScope>>
     */
    public static function runScopes(): array
    {
        return [
            'sites' => [
                'migrationRuns' => static fn(string $id): RunScope
                    => new RunScope(null, new SiteId((int) $id)),
            ],
        ];
    }
}
