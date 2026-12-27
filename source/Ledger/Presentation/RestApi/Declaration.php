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
use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\PlanNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PlanNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\GatherStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\NetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntryFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\ToldSummary;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters\RunJobParametersShape;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters\StartableRunJobParametersShape;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\EntryIdCodec;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\FetchNetworkMigrationRefusalsHandler;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\FetchNetworkMigrationsHandler;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\MigrationFields;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\MigrationStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\RefusalStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews\FetchNetworkOverviewHandler;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews\SiteOverviewStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Overviews\StatusSummaryStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\JobCountsResource;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\JobCountsStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\OutcomeStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\RunStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\InvalidExtensionMapper;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\Refusals;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\ConstantIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Site\Presentation\RestApi\Declaration as SiteDeclaration;
use Polunich\Mihratsiia\Core\Site\Presentation\RestApi\UnreachedMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\ApiBuilder;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\SegmentCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Relationship;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;

/**
 * @internal the part of the REST API that tells what the ledger
 *           and the history hold: the types of its resources,
 *           the relationships it contributes to the types of the sites
 *           and of the jobs, and the route of the overview of the network
 */
final class Declaration
{
    private const string STATUS_SUMMARY_DESCRIPTION
        = 'what a process of the site found when it last checked it,'
        . ' null while it was never checked:'
        . ' its fields filter and sort the sites, as'
        . ' `filter[migrationStatusSummary][outstandingCount][@gt]=0`'
        . ' and `sort=-migrationStatusSummary.outstandingCount`;'
        . ' a site never checked has null in each, so'
        . ' `filter[migrationStatusSummary][checkTime][@null]=true` keeps it';

    private const string NETWORK_OVERVIEW_TYPE = 'migrationNetworkOverviews';

    /**
     * the route of the overview of the network,
     * singular as the one resource it answers with
     */
    private const string NETWORK_OVERVIEW_PATH = '/migrationNetworkOverview';

    /**
     * the routes of what is read below the overview of the network
     */
    private const string NETWORK_MIGRATIONS_PATH
        = self::NETWORK_OVERVIEW_PATH . '/migrations';

    private const string NETWORK_REFUSALS_PATH
        = self::NETWORK_OVERVIEW_PATH . '/migrationRefusals';

    /**
     * the order of the migrations of a page where a request asks for none
     */
    private const string MIGRATION_ORDER = 'targetKind,extensionId,migrationName';

    /**
     * the id of the one overview there is
     */
    private const string NETWORK_OVERVIEW_ID = 'network';

    private const string SITE_OVERVIEW_TYPE = 'migrationSiteOverviews';

    private const string SITE_OVERVIEW_RELATIONSHIP = 'migrationOverview';

    /**
     * the descriptions of the counts, of one run and of the runs of a job
     */
    private const string CHANGED_COUNT_DESCRIPTION
        = 'what was changed: the migrations applied by a migrate run,'
        . ' realigned, marked deleted or forgotten by a repair,'
        . ' undone by a rollback'
        . ' or forgotten by a forget, and the owner a hand-over recorded or'
        . ' handed over, or a forget dropped';

    private const string FAILED_COUNT_DESCRIPTION
        = 'the migrations that failed, or whose undoing did';

    private const string REFUSAL_COUNT_DESCRIPTION
        = 'the extensions and migrations refused';

    private function __construct() {}

    /**
     * the migrations are read below a site alone, by a process of that site,
     * so the module of the sites gives their reader
     *
     * @param Implementation $reader the `CollectionReader` of the relationship
     *                               `migrations` of a site
     */
    public static function migrations(Implementation $reader): ResourceType
    {
        $moment = new NullableCodec(new DateTimeCodec());

        return ResourceType::make('migrations')
            ->id(new EntryIdCodec(), MigrationFields::id(...))
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'extensionId',
                    new StringCodec(1, ExtensionId::MAXIMUM_LENGTH),
                )
                    ->accessor(MigrationFields::accessor('extensionId'))
                    ->description(
                        'the plugin or theme the migration belongs to; the'
                            . ' filter `@containsi` finds it by a part of'
                            . ' its id',
                    ),
                StatusEntryFields::extensionId(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'migrationName',
                    new StringCodec(1, MigrationName::MAXIMUM_LENGTH),
                )
                    ->accessor(MigrationFields::accessor('migrationName'))
                    ->description(
                        sprintf(
                            'the file name without `.php`:'
                                . ' `<yyyy>_<mm>_<dd>_<name>` for a versioned'
                                . ' migration, applied once,'
                                . ' `%s<name>` for a repeatable one,'
                                . ' applied again whenever its file changes',
                            MigrationName::REPEATABLE_PREFIX,
                        ),
                    ),
                StatusEntryFields::migrationName(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'targetKind',
                    new EnumCodec(TargetKind::class),
                )
                    ->accessor(MigrationFields::accessor('targetKind'))
                    ->description(
                        'what the migration applies to, by the directory'
                            . ' of its file: the installation, once whatever'
                            . ' its networks; each network; or each site',
                    ),
                StatusEntryFields::targetKind(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('state', new EnumCodec(State::class))
                    ->accessor(MigrationFields::accessor('state')),
                StatusEntryFields::state(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('isOutstanding', new BooleanCodec())
                    ->accessor(MigrationFields::accessor('isOutstanding'))
                    ->description(
                        'whether a migrate run would apply the migration:'
                            . ' its file is on disk, and it is not applied,'
                            . ' as one marked deleted whose file is back,'
                            . ' or is repeatable and changed since;'
                            . ' a sort puts false before true',
                    ),
                StatusEntryFields::isOutstanding(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'checksum',
                    new NullableCodec(new EnumCodec(ChecksumState::class)),
                )
                    ->accessor(MigrationFields::accessor('checksum'))
                    ->description(
                        'null while no applied row fixes the checksum,'
                            . ' and for a repeatable migration whose file'
                            . ' changed, which the state `outdated` tells;'
                            . ' mismatched once the file of an applied'
                            . ' versioned migration changed, or the file of'
                            . ' an applied migration is gone or cannot be read,'
                            . ' which a migrate run refuses',
                    ),
                StatusEntryFields::checksum(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('startTime', $moment)
                    ->accessor(MigrationFields::accessor('startTime'))
                    ->description(
                        'when the last attempt at the migration began'
                            . ' on the target, or when a baseline recorded it;'
                            . ' null where no row is kept',
                    ),
                StatusEntryFields::startTime(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('finishTime', $moment)
                    ->accessor(MigrationFields::accessor('finishTime'))
                    ->description(
                        'when the migration last finished on the target,'
                            . ' applied, paused or failed, or when a baseline'
                            . ' recorded it; null while an attempt at applying'
                            . ' it runs, and where no row is kept',
                    ),
                StatusEntryFields::finishTime(),
            ))
            ->attribute(Attribute::make(
                'durationMilliseconds',
                new NullableCodec(new IntegerCodec(0)),
            )
                ->accessor(MigrationFields::accessor('durationMilliseconds'))
                ->description(
                    'how long the last attempt ran; 0 while it runs'
                        . ' and for a baseline, null where no row is kept',
                ))
            ->attribute(Attribute::make(
                'error',
                new NullableCodec(new StringCodec()),
            )
                ->accessor(MigrationFields::accessor('error'))
                ->description(
                    'why the last attempt failed, in the locale of the request;'
                        . ' null where it did not fail',
                ))
            ->attribute(Attribute::make(
                'validationError',
                new NullableCodec(new StringCodec()),
            )
                ->accessor(MigrationFields::accessor('validationError'))
                ->description(
                    'why a migrate run refuses the extension over the migration'
                        . ' and what a repair does about it,'
                        . ' as the refusal of the migrate run says it,'
                        . ' in the locale of the request;'
                        . ' null where the checksum is not mismatched',
                ))
            ->relationship(ToOne::make('site', 'sites')
                ->relatedId(MigrationFields::siteId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site the migration applies to, null for'
                        . ' the installation and for the network',
                ))
            ->relationship(ToOne::make('registeringSite', 'sites')
                ->relatedId(MigrationFields::registeringSiteId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site whose code registers the extension'
                        . ' of the migration as it is told here: below a site,'
                        . ' that site; below the overview of the network, the'
                        . ' lowest that registers it and does not refuse it,'
                        . ' one no process of which answered last',
                ))
            ->relationship(ToOne::make('run', 'migrationRuns')
                ->relatedId(MigrationFields::runId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->description(
                    'the run of the last attempt at the migration'
                        . ' on the target, a migrate run or a rollback that'
                        . ' failed; null for a baseline and where no row is'
                        . ' kept; the runs sort by their id alone,'
                        . ' so `run.id` is the one sort through it',
                ))
            ->reader($reader)
            ->description(
                'one migration on the installation, on the network or on one'
                    . ' site, as a process of that site sees it; read below'
                    . ' the site, through its relationship `migrations`,'
                    . ' and those of the installation and of the network,'
                    . ' whichever site registers them, below the overview'
                    . ' of the network (`GET '
                    . self::NETWORK_MIGRATIONS_PATH . '`).'
                    . ' the ledger of an extension is forgotten'
                    . ' (`wp mihratsiia migration forget`,'
                    . ' `Migrator::forget()`) or handed over'
                    . ' (`wp mihratsiia migration hand-over`,'
                    . ' `Migrator::handOver()`),'
                    . ' and every table of the core dropped'
                    . ' (`wp mihratsiia uninstall`, `Core::uninstall()`),'
                    . ' through WP-CLI and the public API alone:'
                    . ' a forgotten ledger has the migrations of the extension'
                    . ' apply again over the data they wrote, a hand-over gives'
                    . ' the rows of an id to other code for good, an uninstall'
                    . ' drops every record of the core, and over the network'
                    . ' whoever holds the session of an operator could do it',
            );
    }

    /**
     * @param Closure(): RunReader $runReader
     * @param array<
     *     string,
     *     array<string, Closure(string): RunScope>,
     * > $scopes the runs a to-many relationship of another type points at, by
     *           the type and the relationship (`RunStore`)
     */
    public static function runs(
        Implementation $permission,
        Closure $runReader,
        array $scopes,
    ): ResourceType {
        $store = Implementation::factory(
            static fn(): RunStore => new RunStore($runReader, $scopes),
        );

        $count = new NullableCodec(new IntegerCodec(0));

        return ResourceType::make('migrationRuns')
            ->idParameter('migrationRunId')
            ->id(
                new NumberIdCodec(),
                static fn(Run $run): string => (string) $run->id->value,
            )
            ->only(OperationKind::FetchCollection, OperationKind::FetchResource)
            ->attribute(
                Attribute::make('networkId', new IntegerCodec(1))
                    ->accessor(
                        static fn(Run $run): int => $run->networkId->value,
                    )
                    ->description(
                        'the network of its site as the run began;'
                            . ' 1 on a single site',
                    ),
            )
            ->attribute(
                Attribute::make(
                    'kind',
                    new EnumCodec(RunKind::class),
                )->accessor(
                    static fn(Run $run): RunKind => $run->kind,
                ),
            )
            ->attribute(
                Attribute::make('state', new EnumCodec(RunState::class))
                    ->accessor(static fn(Run $run): RunState => $run->state)
                    ->description(
                        '`abandoned` where the process that executed it died,'
                            . ' or a failure ended it, before it recorded its'
                            . ' end',
                    ),
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'conclusion',
                    new NullableCodec(new EnumCodec(Conclusion::class)),
                )
                    ->accessor(
                        static fn(Run $run): ?Conclusion
                            => $run->counts?->conclusion(),
                    )
                    ->description(
                        'what the run came to: `error` where a migration'
                            . ' failed, `warning` where the run refused'
                            . ' an extension or a migration,'
                            . ' `success` otherwise;'
                            . ' null for a run that did not finish,'
                            . ' as its counts are.'
                            . ' the filter keeps the runs of the conclusions'
                            . ' it names, `{"conclusion": {"@in": ["error",'
                            . ' "warning"]}}` those with a problem,'
                            . ' and `@null` those that did not finish',
                    ),
                RunFields::conclusion(),
            ))
            ->attribute(Attribute::make('changedCount', $count)
                ->accessor(
                    static fn(Run $run): ?int => $run->counts?->changedCount,
                )
                ->description(self::CHANGED_COUNT_DESCRIPTION))
            ->attribute(Attribute::make('failedCount', $count)
                ->accessor(
                    static fn(Run $run): ?int => $run->counts?->failedCount,
                )
                ->description(self::FAILED_COUNT_DESCRIPTION))
            ->attribute(Attribute::make('refusalCount', $count)
                ->accessor(
                    static fn(Run $run): ?int => $run->counts?->refusalCount,
                )
                ->description(self::REFUSAL_COUNT_DESCRIPTION))
            ->attribute(
                Attribute::make(
                    'isComplete',
                    new NullableCodec(new BooleanCodec()),
                )
                    ->accessor(static fn(Run $run): ?bool => $run->isComplete)
                    ->description(
                        'false where a time limit stopped a migrate run before'
                            . ' everything it had to was done;'
                            . ' null for a run of every other kind'
                            . ' and for one that did not finish',
                    ),
            )
            ->attribute(Attribute::make('refusals', Refusals::codec())
                ->accessor(
                    static fn(Run $run): array
                        => Refusals::worded($run->refusals, Wording::of(...)),
                )
                ->description(
                    'the extensions and migrations the run refused, each'
                        . ' with its `subject`, its `reason` in the locale'
                        . ' of the request and its `targetKinds`:'
                        . ' `installation`, `network` and `site` where'
                        . ' the refusal held a migration of that kind back',
                ))
            ->attribute(
                Attribute::make(
                    'entryPoint',
                    new EnumCodec(EntryPoint::class),
                )->accessor(
                    static fn(Run $run): EntryPoint => $run->origin->entryPoint,
                ),
            )
            ->attribute(
                Attribute::make(
                    'trigger',
                    new NullableCodec(new EnumCodec(Trigger::class)),
                )->accessor(
                    static fn(Run $run): ?Trigger => $run->origin->trigger,
                ),
            )
            ->attribute(
                Attribute::make('userId', new IntegerCodec(0))
                    ->accessor(static fn(Run $run): int => $run->origin->userId)
                    ->description('who asked, 0 for no one'),
            )
            ->attribute(
                Attribute::make(
                    'userName',
                    new NullableCodec(new StringCodec()),
                )
                    ->accessor(
                        static fn(Run $run): ?string
                            => UserName::of($run->origin->userId),
                    )
                    ->description(
                        'the name WordPress shows for who asked;'
                            . ' null for no one and for a user deleted since',
                    ),
            )
            ->attribute(
                Attribute::make('startTime', new DateTimeCodec())->accessor(
                    static fn(Run $run): DateTimeImmutable => $run->startTime,
                ),
            )
            ->attribute(
                Attribute::make(
                    'finishTime',
                    new NullableCodec(new DateTimeCodec()),
                )->accessor(
                    static fn(Run $run): ?DateTimeImmutable => $run->finishTime,
                ),
            )
            ->relationship(ToOne::make('site', 'sites')
                ->relatedId(
                    static fn(Run $run): string => (string) $run->siteId->value,
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site whose process executed it, included as'
                        . ' the network holds it; one the network holds'
                        . ' no longer keeps its identifier'
                        . ' and is not included',
                ))
            ->relationship(ToOne::make('job', 'jobs')
                ->relatedId(
                    static fn(Run $run): string => (string) $run->jobId->value,
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description('the job it was a step of'))
            ->relationship(ToOne::make('undoneRun', 'migrationRuns')
                ->relatedId(self::undoneRunId(...))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description('the migrate run a rollback undid'))
            ->relationship(ToMany::make('outcomes', 'migrationOutcomes')
                ->only(OperationKind::FetchRelated)
                ->notIncludable()
                ->notFilterable()
                ->description(
                    'what each migration came to in the run,'
                        . ' in the order they ended, or the last first',
                ))
            ->reader($store)
            ->loader($store)
            ->permission(OperationKind::FetchCollection, $permission)
            ->permission(OperationKind::FetchResource, $permission)
            ->permission(OperationKind::FetchRelated, $permission)
            ->defaultSort('-id')
            ->description(
                'one run, of the kind `kind` names, as the process that'
                    . ' executed it recorded it, with who asked and from where;'
                    . ' the rows of the ledger it wrote name its id;'
                    . ' it goes with its job as that is deleted.'
                    . ' a migrate run is rolled back'
                    . ' through `wp mihratsiia migration rollback`'
                    . ' and `Migrator::rollBack()` alone:'
                    . ' a rollback runs the `down()` of each migration,'
                    . ' which may destroy data, and over the network'
                    . ' whoever holds the session of an operator could do it',
            );
    }

    /**
     * @param Closure(): RunReader $runReader
     */
    public static function outcomes(Closure $runReader): ResourceType
    {
        return ResourceType::make('migrationOutcomes')
            ->id(
                new PairIdCodec(),
                self::outcomeId(...),
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(
                Attribute::make('extensionId', new StringCodec())->accessor(
                    NumberedRecord::reading(
                        static fn(RunOutcome $outcome): string
                            => $outcome->migrationId->extensionId->value,
                    ),
                ),
            )
            ->attribute(
                Attribute::make('migrationName', new StringCodec())->accessor(
                    NumberedRecord::reading(
                        static fn(RunOutcome $outcome): string
                            => $outcome->migrationId->migrationName->value,
                    ),
                ),
            )
            ->attribute(
                Attribute::make(
                    'targetKind',
                    new NullableCodec(new EnumCodec(TargetKind::class)),
                )
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(RunOutcome $outcome): ?TargetKind
                                => $outcome->target?->kind(),
                        ),
                    )
                    ->description(
                        'null for a repair, which changes every'
                            . ' target that recorded the migration',
                    ),
            )
            ->attribute(
                Attribute::make(
                    'result',
                    new EnumCodec(Result::class),
                )->accessor(
                    NumberedRecord::reading(
                        static fn(RunOutcome $outcome): Result
                            => $outcome->result,
                    ),
                ),
            )
            ->attribute(
                Attribute::make(
                    'durationMilliseconds',
                    new IntegerCodec(0),
                )->accessor(
                    NumberedRecord::reading(
                        static fn(RunOutcome $outcome): int
                            => $outcome->durationMilliseconds,
                    ),
                ),
            )
            ->attribute(
                Attribute::make(
                    'error',
                    new NullableCodec(new StringCodec()),
                )->accessor(
                    NumberedRecord::reading(
                        self::outcomeError(...),
                    ),
                )->description(
                    'why the migration failed, in the locale of the request;'
                        . ' null where it did not fail',
                ),
            )
            ->attribute(
                Attribute::make('messages', new ListCodec(new StringCodec()))
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(RunOutcome $outcome): array
                                => $outcome->messages,
                        ),
                    )
                    ->description('the lines the migration logged'),
            )
            ->relationship(ToOne::make('run', 'migrationRuns')
                ->relatedId(
                    NumberedRecord::reading(
                        static fn(RunOutcome $outcome): string
                            => (string) $outcome->runId->value,
                    ),
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description('the run it is an outcome of'))
            ->relationship(ToOne::make('site', 'sites')
                ->relatedId(
                    NumberedRecord::reading(self::outcomeSiteId(...)),
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site of the target, null for the installation,'
                        . ' for a network and for a repair',
                ))
            ->reader(
                Implementation::factory(
                    static fn(): OutcomeStore => new OutcomeStore($runReader),
                ),
            )
            ->description(
                'what one migration came to in a run;'
                    . ' read below the run,'
                    . ' through its relationship `outcomes`',
            );
    }

    /**
     * the run a rollback undid, as the id of a resource;
     * none where the run undid none
     */
    private static function undoneRunId(Run $run): ?string
    {
        if (null === $run->undoneRunId) {
            return null;
        }

        return (string) $run->undoneRunId->value;
    }

    /**
     * the site of the outcome, as the id of a resource;
     * none where its target is above the sites, or it has no target
     */
    private static function outcomeSiteId(RunOutcome $outcome): ?string
    {
        $siteId = $outcome->target?->siteId;

        if (null === $siteId) {
            return null;
        }

        return (string) $siteId->value;
    }

    /**
     * the run and the number of the outcome in it (`PairIdCodec`)
     *
     * @param NumberedRecord<RunOutcome> $outcome
     */
    private static function outcomeId(NumberedRecord $outcome): string
    {
        return PairIdCodec::of(
            $outcome->record->runId->value,
            $outcome->number,
        );
    }

    /**
     * the reader of the migrations below a site,
     * which a process of the site reads
     *
     * @param Closure(): GatherStatus $gatherStatus
     */
    public static function migrationReader(
        Closure $gatherStatus,
    ): Implementation {
        return Implementation::factory(
            static fn(): MigrationStore => new MigrationStore($gatherStatus),
        );
    }

    /**
     * what the status of a site refuses, read below the site
     * by a process of it, as its migrations are
     *
     * @param Closure(): GatherStatus $gatherStatus
     */
    public static function refusals(Closure $gatherStatus): ResourceType
    {
        return ResourceType::make('migrationRefusals')
            ->id(
                new NumberIdCodec(),
                static fn(NumberedRecord $refusal): string
                    => (string) $refusal->number,
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(Attribute::make('subject', new StringCodec())
                ->accessor(
                    NumberedRecord::reading(
                        static fn(Refusal $refusal): string
                            => $refusal->subject,
                    ),
                )
                ->description('the id of the extension refused'))
            ->attribute(Attribute::make('reason', new StringCodec())
                ->accessor(
                    NumberedRecord::reading(
                        static fn(Refusal $refusal): string
                            => Wording::of($refusal->reason),
                    ),
                )
                ->description('why, in the locale of the request'))
            ->attribute(
                Attribute::make('targetKinds', Refusals::targetKindsCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(Refusal $refusal): array
                                => $refusal->targetKinds,
                        ),
                    )
                    ->description(
                        'what the refusal holds back: `installation`,'
                            . ' `network` and `site` where a migration'
                            . ' of the installation, of the network'
                            . ' or of the site waits behind it',
                    ),
            )
            ->reader(Implementation::factory(
                static fn(): RefusalStore => new RefusalStore($gatherStatus),
            ))
            ->description(
                'an extension a migrate run of the site would refuse, which'
                    . ' holds back a migration of the installation,'
                    . ' of the network or of the site:'
                    . ' it cannot be read, is not installed where WordPress'
                    . ' loads it from, has an id the ledger keeps for other'
                    . ' code, has a baseline that cannot be read or an applied'
                    . ' migration that is invalid, or runs after a refused'
                    . ' one; read below the site, through its relationship'
                    . ' `migrationRefusals`, and numbered in the order'
                    . ' the process refused them. those every site that'
                    . ' registers the extension refuses, which hold back'
                    . ' a migration of the installation or of the network,'
                    . ' are read below the overview of the network'
                    . ' (`GET ' . self::NETWORK_REFUSALS_PATH . '`)',
            );
    }

    /**
     * the runs the relationship `migrationRuns` of a site points at:
     * those a process of the site executed (`RunStore`)
     *
     * @return array<string, array<string, Closure(string): RunScope>>
     */
    public static function siteRunScopes(): array
    {
        return [
            'sites' => [
                'migrationRuns' => static fn(string $id): RunScope
                    => new RunScope(null, new SiteId((int) $id)),
            ],
        ];
    }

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
                        'the migrations of the site a migrate run would apply,'
                            . ' as a process of the site last checked them:'
                            . ' in the state `pending`, `failed`,'
                            . ' `running` (a migrate run that died),'
                            . ' `paused` or `outdated`, or `deleted` with the'
                            . ' file back; `failedCount` tells the failed ones'
                            . ' among them. null where only why the site could'
                            . ' not be asked is kept',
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
                        'the extensions a migrate run of the site would'
                            . ' refuse that hold back a migration of the site:'
                            . ' a missing directory, a misnamed file,'
                            . ' a migration named in two directories'
                            . ' of the extension, a baseline that cannot be'
                            . ' read, code not installed where WordPress loads'
                            . ' it from, an id the ledger keeps for other code,'
                            . ' an applied migration that is invalid,'
                            . ' or a refused extension it runs after',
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
     * the route of the overview reads it (`networkOverview()`)
     */
    public static function networkOverviews(): ResourceType
    {
        return ResourceType::make(self::NETWORK_OVERVIEW_TYPE)
            ->id(
                new ConstantIdCodec(self::NETWORK_OVERVIEW_ID),
                static fn(NetworkOverview $overview): string
                    => self::NETWORK_OVERVIEW_ID,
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
                'the sites whose last check found a refused extension that'
                    . ' holds back a migration of the site',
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
                    . ' to run, which hold back a migration'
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
                    . self::NETWORK_MIGRATIONS_PATH
                    . '` and what is refused by `GET '
                    . self::NETWORK_REFUSALS_PATH . '`',
            );
    }

    /**
     * the migrations of a site in counts, read by a process of the site
     * through the relationship `migrationOverview` of the site alone
     */
    public static function siteOverviews(): ResourceType
    {
        return ResourceType::make(self::SITE_OVERVIEW_TYPE)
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
                'the extensions a migrate run of the site would refuse, which'
                    . ' hold back a migration of the installation,'
                    . ' of the network or of the site: its'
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
                    . self::SITE_OVERVIEW_RELATIONSHIP . '`',
            );
    }

    /**
     * the route of the overview of the network,
     * which answers with the one resource of its type,
     * and those of the migrations above the sites
     * and of their refusals below it
     *
     * @param Implementation $permission the operator alone
     * @param Closure(): ReadNetworkOverview $readNetworkOverview
     * @param Closure(): ReadNetworkStatus $readNetworkStatus
     */
    public static function networkOverview(
        ApiBuilder $restApi,
        Implementation $permission,
        Closure $readNetworkOverview,
        Closure $readNetworkStatus,
    ): void {
        self::readOfNetwork(
            $restApi,
            $permission,
            self::NETWORK_OVERVIEW_PATH,
            static fn(): FetchNetworkOverviewHandler
                => new FetchNetworkOverviewHandler($readNetworkOverview),
        )
            ->name('fetchMigrationNetworkOverview')
            ->responds(ResponseShape::resource(self::NETWORK_OVERVIEW_TYPE))
            ->description(
                'reads the overview of the network: the sites from the'
                    . ' tables of the core, and the migrations'
                    . ' of the installation and of the network'
                    . ' in this request, keeping nothing',
            );
        self::readOfNetwork(
            $restApi,
            $permission,
            self::NETWORK_MIGRATIONS_PATH,
            static fn(): FetchNetworkMigrationsHandler
                => new FetchNetworkMigrationsHandler($readNetworkStatus),
        )
            ->name('fetchNetworkMigrations')
            ->responds(ResponseShape::page('migrations'))
            ->defaultSort(self::MIGRATION_ORDER)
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
            self::NETWORK_REFUSALS_PATH,
            static fn(): FetchNetworkMigrationRefusalsHandler
                => new FetchNetworkMigrationRefusalsHandler($readNetworkStatus),
        )
            ->name('fetchNetworkMigrationRefusals')
            ->responds(ResponseShape::page('migrationRefusals'))
            ->description(
                'reads the extensions every site that registers them refuses'
                    . ' to run, each of which holds back a migration'
                    . ' of the installation or of the network',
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
            ->tag(self::NETWORK_OVERVIEW_TYPE);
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
     * what loads the records of the relationships the ledger contributes
     * to the type `sites` that need a loader, by the name of each
     *
     * @param Closure(): ReadStatusSummaries $readStatusSummaries
     * @param Closure(): ReadSiteOverview $readSiteOverview
     *
     * @return array<string, Closure(): RelatedLoader<covariant object>>
     */
    public static function siteRelatedLoaders(
        Closure $readStatusSummaries,
        Closure $readSiteOverview,
    ): array {
        return [
            StatusSummaryFields::PATH => static fn(): StatusSummaryStore
                => new StatusSummaryStore($readStatusSummaries()),
            self::SITE_OVERVIEW_RELATIONSHIP => static fn(): SiteOverviewStore
                => new SiteOverviewStore($readSiteOverview()),
        ];
    }

    /**
     * what the ledger reads below a site, the relationships it contributes
     * to the type `sites`
     *
     * @return list<Relationship>
     */
    public static function siteRelationships(): array
    {
        return [
            ToOne::make(StatusSummaryFields::PATH, 'migrationStatusSummaries')
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->description(self::STATUS_SUMMARY_DESCRIPTION),
            self::readBySite(
                ToOne::make(
                    self::SITE_OVERVIEW_RELATIONSHIP,
                    self::SITE_OVERVIEW_TYPE,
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
            self::readBySite(ToMany::make('migrations', 'migrations'))
                ->defaultSort(self::MIGRATION_ORDER)
                ->description(
                    'the migrations of the installation, of the network'
                        . ' and of the site, as a process of that site sees'
                        . ' them:'
                        . ' a site that loads other code than this request is'
                        . ' read by a loopback request to it;'
                        . ' an extension it refuses is left out,'
                        . ' and `migrationRefusals` tells why',
                ),
            self::readBySite(
                ToMany::make('migrationRefusals', 'migrationRefusals'),
            )
                ->description(
                    'the extensions a process of the site refuses,'
                        . ' which the migrations leave out',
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
     * a relationship of a site that a process of the site reads,
     * with the errors of that read
     *
     * @template TRelationship of ToMany|ToOne
     *
     * @param TRelationship $relationship
     *
     * @return TRelationship
     */
    private static function readBySite(
        ToMany|ToOne $relationship,
    ): ToMany|ToOne {
        return $relationship
            ->only(OperationKind::FetchRelated)
            ->notIncludable()
            ->notFilterable()
            ->errorResponse(
                OperationKind::FetchRelated,
                InvalidExtensionMapper::STATUS,
                sprintf(
                    InvalidExtensionMapper::DESCRIPTION,
                    InvalidExtensionMapper::CODE,
                ),
            )
            ->errorResponse(
                OperationKind::FetchRelated,
                502,
                sprintf(
                    SiteDeclaration::LOOPBACK_FAILED,
                    'the route',
                    UnreachedMapper::CODE,
                ),
            );
    }

    /**
     * the runs the relationships `migrationRuns` of a job
     * and of a site of a job point at: those the job asked for,
     * on every site and on the one site (`RunStore`)
     *
     * @return array<string, array<string, Closure(string): RunScope>>
     */
    public static function jobRunScopes(): array
    {
        return [
            'jobs' => [
                'migrationRuns' => static fn(string $id): RunScope
                    => new RunScope(new JobId((int) $id), null),
            ],
            'jobSites' => ['migrationRuns' => self::jobSiteRunScope(...)],
        ];
    }

    /**
     * the runs a job asked for on one site, by the id of the site of the job
     */
    private static function jobSiteRunScope(string $id): RunScope
    {
        [$jobNumber, $siteNumber] = PairIdCodec::numbers($id);

        return new RunScope(
            new JobId($jobNumber),
            new SiteId($siteNumber),
        );
    }

    /**
     * registers the parameters of the ledger's kinds of job,
     * as the attribute `parameters` of a job writes them
     *
     * @param Closure(): PlanNetworkMigrateRun $planNetworkMigrateRun
     * @param Closure(): PlanNetworkRepair $planNetworkRepair
     */
    public static function addJobParameterShapes(
        JobParameterShapes $shapes,
        Closure $planNetworkMigrateRun,
        Closure $planNetworkRepair,
    ): void {
        $shapes->register(StartableRunJobParametersShape::check());
        $shapes->register(StartableRunJobParametersShape::migrate());
        $shapes->register(
            StartableRunJobParametersShape::migrateNetwork(
                $planNetworkMigrateRun,
            ),
        );
        $shapes->register(StartableRunJobParametersShape::repair());
        $shapes->register(
            StartableRunJobParametersShape::repairNetwork($planNetworkRepair),
        );
        $shapes->register(RunJobParametersShape::rollBack());
        $shapes->register(RunJobParametersShape::handOver());
        $shapes->register(RunJobParametersShape::forget());
    }

    /**
     * what the work of the ledger's kinds may fail the start or a step
     * of a job with, by status
     *
     * @return array<int, string>
     */
    public static function jobErrorResponses(): array
    {
        return [
            InvalidExtensionMapper::STATUS => sprintf(
                InvalidExtensionMapper::DESCRIPTION,
                InvalidExtensionMapper::CODE,
            ),
        ];
    }

    /**
     * why a job stays for what the ledger keeps of it
     * (`RunDeletionRefusals`)
     *
     * @return list<string>
     */
    public static function jobDeletionRefusals(): array
    {
        return [
            'a row of the ledger names a run of it',
            'a rollback of another job undid a run of it',
            'a run of it is the latest',
        ];
    }

    /**
     * what the ledger reads below a job, the relationships it contributes
     * to the type `jobs`
     *
     * @return list<Relationship>
     */
    public static function jobRelationships(): array
    {
        return [
            self::countsRelationship(
                'what the runs of the job came to,'
                    . ' summed over its sites; null for a job none of whose'
                    . ' runs ran, a check among them',
                'migrationJobCounts',
            ),
            ToMany::make('migrationRuns', 'migrationRuns')
                ->only(OperationKind::FetchRelated)
                ->notIncludable()
                ->notFilterable()
                ->defaultSort('-id')
                ->description(
                    'the runs the job asked for on its sites,'
                        . ' the newest first; a check records none',
                ),
        ];
    }

    /**
     * what the ledger reads below a site of a job,
     * the relationships it contributes to the type `jobSites`
     *
     * @return list<Relationship>
     */
    public static function jobSiteRelationships(): array
    {
        return [
            self::countsRelationship(
                'what the runs of the job came to on the site;'
                    . ' null where none of them ran there',
                'migrationJobSiteCounts',
            ),
            ToMany::make('migrationRuns', 'migrationRuns')
                ->only(OperationKind::FetchRelated)
                ->notIncludable()
                ->notFilterable()
                ->defaultSort('-id')
                ->description(
                    'the runs the job asked for on the site,'
                        . ' one for each call of the site that'
                        . ' executed, the newest first;'
                        . ' the site is read as the job reached it,'
                        . ' so one the network holds'
                        . ' no longer still tells them',
                ),
        ];
    }

    /**
     * @param Closure(): RunReader $runReader
     *
     * @return array<string, Closure(): RelatedLoader<covariant object>>
     */
    public static function jobRelatedLoaders(Closure $runReader): array
    {
        return [
            'migrationCounts' => static fn(): JobCountsStore
                => JobCountsStore::ofJobs($runReader()),
        ];
    }

    /**
     * @param Closure(): RunReader $runReader
     *
     * @return array<string, Closure(): RelatedLoader<covariant object>>
     */
    public static function jobSiteRelatedLoaders(Closure $runReader): array
    {
        return [
            'migrationCounts' => static fn(): JobCountsStore
                => JobCountsStore::ofJobSites($runReader()),
        ];
    }

    /**
     * what the runs of each job came to, summed over its sites,
     * read through the relationship `migrationCounts` of the job alone
     */
    public static function jobCounts(): ResourceType
    {
        return self::countsType(
            'migrationJobCounts',
            new NumberIdCodec(),
            static fn(JobCountsResource $resource): string
                => (string) $resource->jobId->value,
        )
            ->description(
                'what the runs of one job came to,'
                    . ' summed over its sites; read below the job,'
                    . ' through its relationship `migrationCounts`',
            );
    }

    /**
     * what the runs of a job came to on each site of it, read
     * through the relationship `migrationCounts` of the site of the job alone
     */
    public static function jobSiteCounts(): ResourceType
    {
        return self::countsType(
            'migrationJobSiteCounts',
            new PairIdCodec(),
            self::jobSiteCountsId(...),
        )
            ->description(
                'what the runs of one job came to'
                    . ' on one site of it; read below the site of the job,'
                    . ' through its relationship `migrationCounts`',
            );
    }

    /**
     * why the migration failed, in words; none where it did not fail
     */
    private static function outcomeError(RunOutcome $outcome): ?string
    {
        $error = $outcome->error;

        return null === $error ? null : Wording::of($error);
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

    /**
     * the job and the site of the counts (`PairIdCodec`)
     */
    private static function jobSiteCountsId(JobCountsResource $resource): string
    {
        return PairIdCodec::of(
            $resource->jobId->value,
            $resource->siteId->value ?? 0,
        );
    }

    /**
     * a to-one relationship to the counts, its linkage in every document,
     * since it has no route of its own
     */
    private static function countsRelationship(
        string $description,
        string $type,
    ): ToOne {
        return ToOne::make('migrationCounts', $type)
            ->except(
                OperationKind::FetchRelated,
                OperationKind::FetchRelationship,
            )
            ->notFilterable()
            ->notSortable()
            ->description($description);
    }

    /**
     * @param Closure(JobCountsResource): string $id
     */
    private static function countsType(
        string $name,
        SegmentCodec $idCodec,
        Closure $id,
    ): ResourceType {
        $count = new IntegerCodec(0);

        return ResourceType::make($name)
            ->id($idCodec, $id)
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(Attribute::make('changedCount', $count)
                ->accessor(
                    static fn(JobCountsResource $resource): int
                        => $resource->counts->changedCount,
                )
                ->description(self::CHANGED_COUNT_DESCRIPTION))
            ->attribute(Attribute::make('failedCount', $count)
                ->accessor(
                    static fn(JobCountsResource $resource): int
                        => $resource->counts->failedCount,
                )
                ->description(self::FAILED_COUNT_DESCRIPTION))
            ->attribute(Attribute::make('refusalCount', $count)
                ->accessor(
                    static fn(JobCountsResource $resource): int
                        => $resource->counts->refusalCount,
                )
                ->description(self::REFUSAL_COUNT_DESCRIPTION));
    }
}
