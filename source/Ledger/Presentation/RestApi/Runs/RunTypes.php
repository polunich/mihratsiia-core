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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs;

use Closure;
use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\MigrationIdFields;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\Refusals;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\SiteRead;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\TargetFields;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal the runs the history keeps, and what each migration came to in one
 */
final class RunTypes
{
    private function __construct() {}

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
                ->description(JobCountsTypes::CHANGED))
            ->attribute(Attribute::make('failedCount', $count)
                ->accessor(
                    static fn(Run $run): ?int => $run->counts?->failedCount,
                )
                ->description(JobCountsTypes::FAILED))
            ->attribute(Attribute::make('refusalCount', $count)
                ->accessor(
                    static fn(Run $run): ?int => $run->counts?->refusalCount,
                )
                ->description(JobCountsTypes::REFUSED))
            ->attribute(
                Attribute::make(
                    'isComplete',
                    new NullableCodec(new BooleanCodec()),
                )
                    ->accessor(static fn(Run $run): ?bool => $run->isComplete)
                    ->description(
                        'false where a time limit stopped'
                            . ' a migrate run or a rollback'
                            . ' before its end;'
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
            ->relationship(SiteRead::of(
                ToMany::make('rollbackMigrations', 'rollbackMigrations'),
            )
                ->description(
                    'the migrations a rollback of the run would undo,'
                        . ' in its order; none for a run of another kind',
                ))
            ->relationship(SiteRead::of(
                ToMany::make('rollbackRefusals', 'rollbackRefusals'),
            )
                ->description(
                    'why a rollback of the run would undo nothing;'
                        . ' none where it would undo its migrations',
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
                    . ' and `RollbackControl::rollBack()` alone:'
                    . ' a rollback runs the `down()` of each migration,'
                    . ' which may destroy data, and over the network'
                    . ' whoever holds the session of an operator could do it.'
                    . ' what it would undo is read through the relationships'
                    . ' `rollbackMigrations` and `rollbackRefusals`.'
                    . ' every run of a job is rolled back at once through'
                    . ' `wp mihratsiia migration rollback --job=<id>` and'
                    . ' `RollbackControl::startJobRollback()`, and what that would'
                    . ' undo is read through the same relationships of each of'
                    . ' the `sites` of the job, a site at a time: a process'
                    . ' of each site reads its part, and all the parts'
                    . ' may take longer than a request may last',
            );
    }

    /**
     * @param Closure(): RunReader $runReader
     */
    public static function outcomes(Closure $runReader): ResourceType
    {
        $names = new MigrationIdFields(NumberedRecord::reading(
            static fn(RunOutcome $outcome): MigrationId
                => $outcome->migrationId,
        ));

        return ResourceType::make('migrationOutcomes')
            ->id(
                new PairIdCodec(),
                self::outcomeId(...),
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute($names->extensionId())
            ->attribute($names->migrationName())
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
                        'null where the run changed every target that recorded'
                            . ' the migration, as a repair that realigns it'
                            . ' does',
                    ),
            )
            ->attribute(
                Attribute::make(
                    'targetCount',
                    new NullableCodec(new IntegerCodec(0)),
                )->accessor(
                    NumberedRecord::reading(
                        static fn(RunOutcome $outcome): ?int
                            => $outcome->targetCount,
                    ),
                )->description(
                    'how many targets the run changed where `targetKind`'
                        . ' is null; null where the outcome is of one target,'
                        . ' and for a run of a version of the core'
                        . ' below 1.0.0-rc.3, which counted none',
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
                    ->description(
                        'the lines the migration logged, after one for each'
                            . ' migration of another extension that was to wait'
                            . ' for it and was applied before',
                    ),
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
                ->relatedId(NumberedRecord::reading(
                    static fn(RunOutcome $outcome): ?string
                        => TargetFields::siteId($outcome->target),
                ))
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site of the target, null for the installation,'
                        . ' for a network and where the run changed every'
                        . ' target that recorded the migration',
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
     * why the migration failed, in words; none where it did not fail
     */
    private static function outcomeError(RunOutcome $outcome): ?string
    {
        $error = $outcome->error;

        return null === $error ? null : Wording::of($error);
    }
}
