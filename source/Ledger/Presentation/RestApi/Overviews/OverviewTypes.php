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
use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\NetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\ToldSummary;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NetworkPaths;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\ConstantIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal the migrations in counts: of a site as its last check found them,
 *           of a site as a process of it reads them, and of the network
 */
final class OverviewTypes
{
    public const string NETWORK = 'migrationNetworkOverviews';

    public const string SITE = 'migrationSiteOverviews';

    /**
     * the relationship of a site its overview is read through
     */
    public const string RELATIONSHIP = 'migrationOverview';

    /**
     * the id of the one overview of the network there is
     */
    private const string NETWORK_ID = 'network';

    private function __construct() {}

    /**
     * what a process of each site found when it last checked it,
     * one summary per site, read through the relationship
     * `migrationStatusSummary` of the site alone
     */
    public static function statusSummaries(): ResourceType
    {
        $count = new NullableCodec(new IntegerCodec(0));

        return ResourceType::make('migrationStatusSummaries')
            ->id(
                new NumberIdCodec(),
                static fn(ToldSummary $told): string
                    => (string) $told->summary->siteId->value,
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make('outstandingCount', $count)
                    ->accessor(
                        static fn(ToldSummary $told): ?int
                            => $told->summary->outstandingCount,
                    )
                    ->description(
                        'the migrations of the site a migrate run would apply'
                            . ' (`isOutstanding` of a migration),'
                            . ' as a process of the site'
                            . ' last checked them;'
                            . ' `failedCount` tells the failed ones'
                            . ' among them.'
                            . ' null where only why the site could not'
                            . ' be asked is kept',
                    ),
                StatusSummaryFields::outstandingCount(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('failedCount', $count)
                    ->accessor(
                        static fn(ToldSummary $told): ?int
                            => $told->summary->failedCount,
                    )
                    ->description(
                        'the migrations of the site in the state `failed`;'
                            . ' the next migrate run tries them again',
                    ),
                StatusSummaryFields::failedCount(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('invalidCount', $count)
                    ->accessor(
                        static fn(ToldSummary $told): ?int
                            => $told->summary->invalidCount,
                    )
                    ->description(
                        'the applied migrations of the site whose checksum is'
                            . ' `mismatched`; a migrate run refuses their'
                            . ' extension until a repair',
                    ),
                StatusSummaryFields::invalidCount(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('refusalCount', $count)
                    ->accessor(
                        static fn(ToldSummary $told): ?int
                            => $told->summary->refusalCount,
                    )
                    ->description(
                        'the extensions and migrations a migrate run of the'
                            . ' site would refuse, which hold back a migration'
                            . ' of the site: a missing directory, a misnamed'
                            . ' file, a migration named in two directories of'
                            . ' the extension, a baseline that cannot be read,'
                            . ' code not installed where WordPress loads it'
                            . ' from, an id the ledger keeps for other code,'
                            . ' an applied migration that is invalid, a'
                            . ' migration the extension removed before the'
                            . ' site applied it, a refused extension it runs'
                            . ' after, or a migration of another extension'
                            . ' that is needed and not applied',
                    ),
                StatusSummaryFields::refusalCount(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'checkTime',
                    new NullableCodec(new DateTimeCodec()),
                )
                    ->accessor(
                        static fn(ToldSummary $told): ?DateTimeImmutable
                            => $told->summary->checkTime,
                    )
                    ->description(
                        'when a process of the site last checked it,'
                            . ' which the counts are as old as;'
                            . ' null where only why the site could not be'
                            . ' asked is kept',
                    ),
                StatusSummaryFields::checkTime(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'error',
                    new NullableCodec(new StringCodec()),
                )
                    ->accessor(self::summaryError(...))
                    ->description(
                        'why the last loopback request to a process of the site'
                            . ' failed, beside what its last check found,'
                            . ' in the locale of the request;'
                            . ' null once it checked itself again',
                    ),
                StatusSummaryFields::error(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('isStale', new NullableCodec(new BooleanCodec()))
                    ->accessor(
                        static fn(ToldSummary $told): ?bool => $told->isStale,
                    )
                    ->description(
                        'whether the check is stale, so the counts may be'
                            . ' out of date: the plugins or the theme of the'
                            . ' site changed since; what it read of an extension'
                            . ' differs since, as a migration file of the'
                            . ' site, whether its code is installed, runs on'
                            . ' the network or can be read, and why a run'
                            . ' refuses it; or the code of an extension'
                            . ' changed and a site checked since registers'
                            . ' it in a form this site does not hold.'
                            . ' a check of the site clears it. null where'
                            . ' only why the site could not be asked is kept;'
                            . ' a sort puts false before true',
                    ),
                StatusSummaryFields::isStale(),
            ))
            ->description(
                'what a process of a site found when it last checked the site,'
                    . ' kept so that the network reads every site at once:'
                    . ' a process of the site checks it after each run of'
                    . ' the site it serves, and in a check job;'
                    . ' read through the relationship'
                    . ' `migrationStatusSummary` of the site, with `include`',
            );
    }

    /**
     * the overview of the network, one resource with no route of its type:
     * the route of the overview reads it (`NetworkRoutes`)
     */
    public static function networkOverviews(): ResourceType
    {
        return ResourceType::make(self::NETWORK)
            ->id(
                new ConstantIdCodec(self::NETWORK_ID),
                static fn(NetworkOverview $overview): string
                    => self::NETWORK_ID,
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(self::overviewCount(
                'siteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->siteCount,
                'every site of the network that is not blocked,'
                    . ' those never checked included',
            ))
            ->attribute(self::overviewCount(
                'blockedSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->blockedSiteCount,
                'the sites WordPress blocks, archived, spam or deleted'
                    . ' (`isBlocked` of a site): no other count holds them',
            ))
            ->attribute(self::overviewCount(
                'neverCheckedSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->neverCheckedSiteCount(),
                'the sites no process of which ever checked them',
            ))
            ->attribute(self::overviewCount(
                'staleSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->sites->staleSiteCount,
                'the sites whose last check is stale (`isStale` of their'
                    . ' status summary), so what it counts there may be'
                    . ' out of date',
            ))
            ->attribute(self::overviewCount(
                'outstandingSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->sites->outstandingSiteCount,
                'the sites whose last check found a migration a migrate run'
                    . ' would apply, a failed one included',
            ))
            ->attribute(self::overviewCount(
                'failedSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->sites->failedSiteCount,
                'the sites whose last check found a failed migration',
            ))
            ->attribute(self::overviewCount(
                'invalidSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->sites->invalidSiteCount,
                'the sites whose last check found an applied migration'
                    . ' a migrate run refuses its extension over',
            ))
            ->attribute(self::overviewCount(
                'refusedSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->sites->refusedSiteCount,
                'the sites whose last check found an extension or a migration'
                    . ' refused, which holds back a migration of the site',
            ))
            ->attribute(self::overviewCount(
                'unreachedSiteCount',
                static fn(NetworkOverview $overview): int
                    => $overview->sites->unreachedSiteCount,
                'the sites whose status summary holds an `error`:'
                    . ' no process of theirs could be asked, and none'
                    . ' checked the site since',
            ))
            ->attribute(
                Attribute::make(
                    'oldestCheckTime',
                    new NullableCodec(new DateTimeCodec()),
                )
                    ->accessor(
                        static fn(NetworkOverview $overview): ?DateTimeImmutable
                            => $overview->sites->oldestCheckTime,
                    )
                    ->description(
                        'the check time of the site checked longest ago:'
                            . ' the counts of what the checks found are'
                            . ' no older than it; null while no site'
                            . ' was checked',
                    ),
            )
            ->attribute(self::overviewCount(
                'networkOutstandingCount',
                static fn(NetworkOverview $overview): int
                    => $overview->network->outstandingCount,
                'the migrations of the installation and of the network'
                    . ' a migrate run would apply, whichever site registers'
                    . ' them, as they stand at the request, the failed ones'
                    . ' included',
            ))
            ->attribute(self::overviewCount(
                'networkFailedCount',
                static fn(NetworkOverview $overview): int
                    => $overview->network->failedCount,
                'the failed migrations of the installation'
                    . ' and of the network, as they stand at the request',
            ))
            ->attribute(self::overviewCount(
                'networkInvalidCount',
                static fn(NetworkOverview $overview): int
                    => $overview->network->invalidCount,
                'the applied migrations of the installation'
                    . ' and of the network a migrate run refuses their'
                    . ' extension over, as they stand at the request',
            ))
            ->attribute(self::overviewCount(
                'networkRefusalCount',
                static fn(NetworkOverview $overview): int
                    => $overview->network->refusalCount,
                'the extensions every site that registers them refuses'
                    . ' to run, and the migrations refused because one they'
                    . ' need is not applied, which hold back a migration'
                    . ' of the installation or of the network',
            ))
            ->description(
                'the migrations of the network at a glance: the sites counted'
                    . ' by what their last checks found, which no site is'
                    . ' asked for, and the migrations of the installation'
                    . ' and of the network counted as they stand,'
                    . ' whichever site registers them.'
                    . ' there is one overview, so its id is always `network`.'
                    . ' the sites of a count are listed by the filter of'
                    . ' `sites` on `migrationStatusSummary`, the migrations'
                    . ' above the sites by `GET '
                    . NetworkPaths::MIGRATIONS
                    . '` and what is refused by `GET '
                    . NetworkPaths::REFUSALS . '`',
            );
    }

    /**
     * the migrations of a site in counts, read by a process of the site
     * through the relationship `migrationOverview` of the site alone
     */
    public static function siteOverviews(): ResourceType
    {
        return ResourceType::make(self::SITE)
            ->id(
                new NumberIdCodec(),
                static fn(SiteOverview $overview): string
                    => (string) $overview->siteId->value,
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(self::overviewCount(
                'outstandingCount',
                static fn(SiteOverview $overview): int
                    => $overview->counts->outstandingCount,
                'the migrations of the installation, of the network and'
                    . ' of the site a migrate run of the site would apply,'
                    . ' the failed ones included: those `isOutstanding`'
                    . ' of its `migrations` keeps',
            ))
            ->attribute(self::overviewCount(
                'failedCount',
                static fn(SiteOverview $overview): int
                    => $overview->counts->failedCount,
                'the migrations of the installation, of the network and'
                    . ' of the site in the state `failed`;'
                    . ' the next migrate run tries them again',
            ))
            ->attribute(self::overviewCount(
                'invalidCount',
                static fn(SiteOverview $overview): int
                    => $overview->counts->invalidCount,
                'the applied migrations of the installation, of the network'
                    . ' and of the site whose checksum is `mismatched`;'
                    . ' a migrate run refuses their extension until a repair',
            ))
            ->attribute(self::overviewCount(
                'refusalCount',
                static fn(SiteOverview $overview): int
                    => $overview->counts->refusalCount,
                'the extensions and migrations a migrate run of the site'
                    . ' would refuse, which hold back a migration'
                    . ' of the installation, of the network or of the site: its'
                    . ' `migrationRefusals`',
            ))
            ->description(
                'the migrations of one site at a glance: those of the'
                    . ' installation, of the network and of the site'
                    . ' in counts, as they stand while a process of the site'
                    . ' reads them, so what a migrate run of the site would'
                    . ' find. what the last check of the site found, those'
                    . ' above it left out, is its `migrationStatusSummary`;'
                    . ' read below the site, through its relationship `'
                    . self::RELATIONSHIP . '`',
            );
    }

    /**
     * a count of an overview, of the network or of a site
     *
     * @template TOverview of NetworkOverview|SiteOverview
     *
     * @param Closure(TOverview): int $accessor
     */
    private static function overviewCount(
        string $name,
        Closure $accessor,
        string $description,
    ): Attribute {
        return Attribute::make($name, new IntegerCodec(0))
            ->accessor($accessor)
            ->description($description);
    }

    /**
     * why no process of the site could be asked the last time, in words;
     * none where the summary keeps no such reason
     */
    private static function summaryError(ToldSummary $told): ?string
    {
        $error = $told->summary->error;

        if (null === $error) {
            return null;
        }

        return Wording::of($error);
    }
}
