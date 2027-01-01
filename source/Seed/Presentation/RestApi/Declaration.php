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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\RestApi;

use Closure;
use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\RefusalFields;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\TargetFields;
use Polunich\Mihratsiia\Core\Seed\Application\ReadOutcomes;
use Polunich\Mihratsiia\Core\Seed\Application\ReadRefusals;
use Polunich\Mihratsiia\Core\Seed\Application\ReadSeeds;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedList;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\KeptOutcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\OutcomeFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\KeptRefusal;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberedRecords;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Relationship;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;

/**
 * @internal the part of the REST API that tells of the seeds:
 *           those the site of the request has, what a run would refuse,
 *           and what each came to in a job,
 *           through a relationship the seeds add to the type `jobs`.
 *           it only reads, for the reasons `LEFT_OUT` gives
 */
final class Declaration
{
    /**
     * what the interface leaves out and why, for its documentation
     */
    private const string LEFT_OUT
        = 'no client runs a seed or creates the file of one: whoever holds'
        . ' the session of an operator would write test data into a live site,'
        . ' which nothing undoes, or code into its files. `wp mihratsiia seed`'
        . ' and `Core::seeder()` do both';

    private function __construct() {}

    /**
     * @param Implementation $permission the operator alone
     * @param Closure(): ReadSeeds $readSeeds
     */
    public static function seeds(
        Implementation $permission,
        Closure $readSeeds,
    ): ResourceType {
        $seeds = static fn(SeedList $list): array => $list->seeds;

        return self::listOfSite('seeds', $permission, $readSeeds, $seeds)
            ->attribute(
                Attribute::make('extensionId', new StringCodec())->accessor(
                    NumberedRecord::reading(
                        static fn(SeedFile $seed): string
                            => $seed->extensionId->value,
                    ),
                ),
            )
            ->attribute(
                Attribute::make('seedName', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(SeedFile $seed): string
                                => $seed->name->value,
                        ),
                    )
                    ->description('the file name of the seed without `.php`'),
            )
            ->attribute(TargetFields::kind(NumberedRecord::reading(
                static fn(SeedFile $seed): TargetKind => $seed->targetKind,
            ))->description('what the seed fills'))
            ->attribute(
                Attribute::make('path', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(SeedFile $seed): string => $seed->path,
                        ),
                    )
                    ->description('the file'),
            )
            ->description(
                'a seed of an extension the site of the request runs: a file'
                    . ' that fills its tables with data for development,'
                    . ' a demonstration or tests, numbered in the order a run'
                    . ' takes them: those of the installation, of the network'
                    . ' and of the site. a file is found by its name and not'
                    . ' loaded, so what it returns is seen by a run alone. '
                    . self::LEFT_OUT,
            );
    }

    /**
     * @param Implementation $permission the operator alone
     * @param Closure(): ReadSeeds $readSeeds
     * @param Wordings $wordings the reasons of every module in words:
     *                           an extension is refused for its migrations too
     */
    public static function refusals(
        Implementation $permission,
        Closure $readSeeds,
        Wordings $wordings,
    ): ResourceType {
        $refusals = static fn(SeedList $list): array => $list->refusals;
        $fields   = new RefusalFields(
            NumberedRecord::reading(
                static fn(Refusal $refusal): Refusal => $refusal,
            ),
            $wordings->of(...),
        );

        return self::listOfSite(
            'seedRefusals',
            $permission,
            $readSeeds,
            $refusals,
        )
            ->attribute(
                $fields->subject()
                    ->description('the id of the extension refused'),
            )
            ->attribute($fields->reason())
            ->attribute(
                $fields->targetKinds()
                    ->description('the kinds of target whose seeds it holds back'),
            )
            ->description(
                'an extension whose seeds a run on the site of the request would'
                    . ' refuse: it has migrations to apply or is refused'
                    . ' itself, it runs after such an extension, or a file'
                    . ' of its seeds cannot take part; numbered in the order'
                    . ' the process refused them',
            );
    }

    /**
     * @param Closure(): ReadOutcomes $readOutcomes
     * @param Wordings $wordings the reasons of every module in words,
     *                           as a seed may fail for one of any module
     */
    public static function outcomes(
        Closure $readOutcomes,
        Wordings $wordings,
    ): ResourceType {
        return ResourceType::make('seedOutcomes')
            ->id(
                new NumberIdCodec(),
                static fn(KeptOutcome $kept): string => (string) $kept->id,
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(
                Attribute::make('extensionId', new StringCodec())->accessor(
                    static fn(KeptOutcome $kept): string
                        => $kept->outcome->seedId->extensionId->value,
                ),
            )
            ->attribute(
                Attribute::make('seedName', new StringCodec())
                    ->accessor(
                        static fn(KeptOutcome $kept): string
                            => $kept->outcome->seedId->seedName->value,
                    )
                    ->description('the file name of the seed without `.php`'),
            )
            ->attribute(TargetFields::kind(
                static fn(KeptOutcome $kept): TargetKind
                    => $kept->outcome->target->kind(),
            ))
            ->attribute(QueryableAttribute::of(
                Attribute::make('state', new EnumCodec(State::class))
                    ->accessor(
                        static fn(KeptOutcome $kept): State
                            => $kept->outcome->state,
                    )
                    ->description(
                        '`paused`, a batched seed the time limit stopped,'
                            . ' which the next call of the job goes on with;'
                            . ' `running`, one a call runs, or one whose call'
                            . ' died, which the next call takes on',
                    ),
                OutcomeFields::state(),
            ))
            ->attribute(
                Attribute::make('startTime', new DateTimeCodec())
                    ->accessor(
                        static fn(KeptOutcome $kept): DateTimeImmutable
                            => $kept->outcome->startTime,
                    )
                    ->description('when the job first ran the seed there'),
            )
            ->attribute(
                Attribute::make(
                    'finishTime',
                    new NullableCodec(new DateTimeCodec()),
                )
                    ->accessor(
                        static fn(KeptOutcome $kept): ?DateTimeImmutable
                            => $kept->outcome->finishTime,
                    )
                    ->description(
                        'when the seed completed or failed; null before',
                    ),
            )
            ->attribute(
                Attribute::make('error', new NullableCodec(new StringCodec()))
                    ->accessor(
                        static fn(KeptOutcome $kept): ?string
                            => self::error($kept, $wordings),
                    )
                    ->description(
                        'why the seed failed, in the locale of the request;'
                            . ' null where it did not fail',
                    ),
            )
            ->attribute(
                Attribute::make('messages', new ListCodec(new StringCodec()))
                    ->accessor(
                        static fn(KeptOutcome $kept): array
                            => $kept->outcome->messages,
                    )
                    ->description('the lines the seed logged'),
            )
            ->relationship(
                self::linked(ToOne::make('job', 'jobs'))
                    ->relatedId(
                        static fn(KeptOutcome $kept): string
                            => (string) $kept->jobId->value,
                    )
                    ->description('the job that ran the seed'),
            )
            ->relationship(
                ToOne::make('site', 'sites')
                    ->relatedId(
                        static fn(KeptOutcome $kept): ?string
                            => TargetFields::siteId($kept->outcome->target),
                    )
                    ->except(
                        OperationKind::FetchRelated,
                        OperationKind::FetchRelationship,
                    )
                    ->notFilterable()
                    ->notSortable()
                    ->description(
                        'the site of the target, null for the installation'
                            . ' and for a network. it is included as'
                            . ' the network holds it; one the network holds'
                            . ' no longer keeps its identifier'
                            . ' and is not included',
                    ),
            )
            ->reader(
                Implementation::factory(
                    static fn(): OutcomeStore
                        => new OutcomeStore($readOutcomes),
                ),
            )
            ->description(
                'what one seed came to on one target in a job, over every call'
                    . ' of the job; read below the job, through'
                    . ' its relationship `seedOutcomes`',
            );
    }

    /**
     * @param Closure(): ReadRefusals $readRefusals
     * @param Wordings $wordings the reasons of every module in words:
     *                           an extension is refused for its migrations too
     */
    public static function jobRefusals(
        Closure $readRefusals,
        Wordings $wordings,
    ): ResourceType {
        $fields = new RefusalFields(
            static fn(KeptRefusal $kept): Refusal => $kept->refusal,
            $wordings->of(...),
        );

        return ResourceType::make('seedJobRefusals')
            ->id(
                new NumberIdCodec(),
                static fn(KeptRefusal $kept): string => (string) $kept->id,
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(
                $fields->subject()
                    ->description('the id of the extension refused'),
            )
            ->attribute($fields->reason())
            ->attribute(
                $fields->targetKinds()
                    ->description('the kinds of target whose seeds it held back'),
            )
            ->relationship(
                self::linked(ToOne::make('job', 'jobs'))
                    ->relatedId(
                        static fn(KeptRefusal $kept): string
                            => (string) $kept->jobId->value,
                    )
                    ->description('the job that did not run the seeds'),
            )
            ->relationship(
                self::linked(ToOne::make('site', 'sites'))
                    ->relatedId(
                        static fn(KeptRefusal $kept): string
                            => (string) $kept->siteId->value,
                    )
                    ->description('the site whose process refused them'),
            )
            ->reader(
                Implementation::factory(
                    static fn(): RefusalStore
                        => new RefusalStore($readRefusals),
                ),
            )
            ->description(
                'an extension whose seeds a job did not run on a site of it,'
                    . ' and why, as the last call of the site told;'
                    . ' read below the job or the site of the job, through'
                    . ' its relationship `seedJobRefusals`. what a run would'
                    . ' refuse is told by the type `seedRefusals`',
            );
    }

    /**
     * @return list<Relationship>
     */
    public static function jobRelationships(): array
    {
        return [
            ToMany::make('seedOutcomes', 'seedOutcomes')
                ->only(OperationKind::FetchRelated)
                ->notIncludable()
                ->notFilterable()
                ->description(
                    'what each seed came to on each target, in the order'
                        . ' they began; a job of another kind than `seed/run`'
                        . ' has none',
                ),
            self::refusalsRelationship(
                'the extensions whose seeds the job did not run,'
                    . ' on each site of it; a job of another kind'
                    . ' than `seed/run` has none',
            ),
        ];
    }

    /**
     * @return list<Relationship>
     */
    public static function jobSiteRelationships(): array
    {
        return [
            self::refusalsRelationship(
                'the extensions whose seeds the job did not run on the site;'
                    . ' the site is read as the job reached it, so one'
                    . ' the network holds no longer still tells them',
            ),
        ];
    }

    /**
     * registers the parameters of a run of seeds,
     * as the attribute `parameters` of a job writes them
     */
    public static function addJobParameterShapes(
        JobParameterShapes $shapes,
    ): void {
        $shapes->register(new SeedJobParametersShape());
    }

    /**
     * a list the process of the request reads of its own site, a collection
     * alone: a record is named by its number in the list
     *
     * @template T
     *
     * @param Closure(): ReadSeeds $readSeeds
     * @param Closure(SeedList): list<T> $list
     */
    private static function listOfSite(
        string $type,
        Implementation $permission,
        Closure $readSeeds,
        Closure $list,
    ): ResourceType {
        return NumberedRecords::type($type)
            ->only(OperationKind::FetchCollection)
            ->permission(OperationKind::FetchCollection, $permission)
            ->queryParameter(
                OperationKind::FetchCollection,
                NamedExtensions::NAME,
                NamedExtensions::queryCodec(),
            )
            ->reader(Implementation::factory(
                static fn(): SeedListStore
                    => new SeedListStore($readSeeds, $list),
            ));
    }

    private static function refusalsRelationship(
        string $description,
    ): Relationship {
        return ToMany::make('seedJobRefusals', 'seedJobRefusals')
            ->only(OperationKind::FetchRelated)
            ->notIncludable()
            ->notFilterable()
            ->description($description);
    }

    /**
     * a relationship that links another type and has no route of its own
     */
    private static function linked(ToOne $relationship): ToOne
    {
        return $relationship
            ->except(
                OperationKind::FetchRelated,
                OperationKind::FetchRelationship,
            )
            ->notIncludable()
            ->notFilterable()
            ->notSortable();
    }

    private static function error(
        KeptOutcome $kept,
        Wordings $wordings,
    ): ?string {
        $error = $kept->outcome->error;

        return null === $error ? null : $wordings->of($error);
    }
}
