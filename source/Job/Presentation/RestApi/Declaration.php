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

namespace Polunich\Mihratsiia\Core\Job\Presentation\RestApi;

use Closure;
use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Job\Application\Delete\Delete;
use Polunich\Mihratsiia\Core\Job\Application\Perform\PerformStep;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Start;
use Polunich\Mihratsiia\Core\Job\Application\Perform\Stop;
use Polunich\Mihratsiia\Core\Job\Application\Read\Reader;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\Job;
use Polunich\Mihratsiia\Core\Job\Domain\JobFields;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteFields;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\Policy;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\ExplainedStoppage;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\StopCause;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\DeletionRefusedMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\NotFoundMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\ParametersTooLargeMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\PerformedElsewhereMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations\BatchDeleteHandler;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations\Creator;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations\Deleter;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations\PerformStepHandler;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations\StepMeta;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Operations\Updater;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Stores\JobRelatedLoader;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Stores\JobSiteStore;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Stores\JobStore;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\FilterCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryableAttribute;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\LockHeldMapper;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\ApiBuilder;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\DateTimeCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\BodyShape;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Relationship;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;

/**
 * @internal the part of the REST API that tells of the jobs:
 *           the types `jobs` and `jobSites`, the step of a job,
 *           and the sites read below a job, through its relationship `sites`;
 *           what a module keeps of a job and of a site of it is read below
 *           them, through the relationships it contributes
 */
final class Declaration
{
    public const string JOB_STEP_PATH = '/jobs/{' . PerformStepHandler::JOB_ID
        . '}/step';

    /**
     * a literal beside `/jobs/{jobId}`, which no id of a job matches;
     * the custom method of a batch deletion as google's API improvement
     * proposals name it, `batchDelete`, the literal of a path taking
     * no `:` before it
     */
    public const string JOBS_BATCH_DELETE_PATH = '/jobs/batchDelete';

    private const string JOB_GONE
        = 'the job is gone since the request found it, `%s`:'
        . ' another request deleted it';

    private function __construct() {}

    /**
     * the step of a job, a site served in the time of the request
     *
     * @param Closure(): PerformStep $performJobStep
     * @param Closure(): Limits $requestLimits
     * @param JobParameterShapes $shapes the kinds a client may start
     * @param Wordings $wordings the reasons of every module in words
     * @param array<int, string> $errorResponses what the work of a kind
     *                                           may fail with, by status,
     *                                           as the modules that add
     *                                           the kinds declare it
     */
    public static function step(
        ApiBuilder $restApi,
        Implementation $permission,
        Closure $performJobStep,
        Closure $requestLimits,
        JobParameterShapes $shapes,
        Wordings $wordings,
        array $errorResponses,
    ): void {
        $step = $restApi->post(
            self::JOB_STEP_PATH,
            Implementation::factory(
                static fn(): PerformStepHandler
                    => new PerformStepHandler(
                        $performJobStep,
                        $requestLimits,
                        $shapes,
                        $wordings,
                    ),
            ),
        )
            ->bind(PerformStepHandler::JOB_ID, 'jobs')
            ->name('performJobStep')
            ->responds(ResponseShape::meta(StepMeta::response()))
            ->permission($permission);

        $responses = [
            403 => sprintf(
                'a job of a kind no client starts, `%s`',
                PerformStepHandler::KIND_REFUSED,
            ),
            404 => sprintf(self::JOB_GONE, NotFoundMapper::CODE),
            409 => sprintf(
                'a job another process performs, `%s`; a job as many steps of'
                    . ' which are under way as it serves at a time, `%s`:'
                    . ' the same step succeeds once one of them ended,'
                    . ' and one that never ends is taken for gone'
                    . ' after %d seconds',
                PerformedElsewhereMapper::PERFORMED,
                PerformedElsewhereMapper::STEP_UNDER_WAY,
                Policy::SILENCE_SECONDS,
            ),
        ];

        foreach ($errorResponses as $status => $description) {
            $responses[$status] = isset($responses[$status])
                ? $responses[$status] . '; ' . $description
                : $description;
        }

        foreach ($responses as $status => $description) {
            $step->errorResponse($status, $description);
        }

        $step
            ->tag('jobs')
            ->description(
                'serves one site of the job within the time this request'
                    . ' has: each site of the job once, in the order of their'
                    . ' ids, then those whose work was not done, each called'
                    . ' again until it is, as long as its calls move that work'
                    . ' on. a job left running, whoever started it, is'
                    . ' taken on from where it was left. a site another process'
                    . ' serves is reached by'
                    . ' a loopback request; a site no process served is told in'
                    . ' `reason` and the job goes on;'
                    . ' another process holding the lock stops the job,'
                    . ' and so does a failure of the process that serves the'
                    . ' site, whichever it is. a client sends as many steps at'
                    . ' a time as the job tells in `concurrency`; one past'
                    . ' them, another client\'s included, is refused, and so'
                    . ' is any step while a process performs the job.'
                    . ' a client that got no answer to a step asks again:'
                    . ' no two steps serve one call of a site.'
                    . ' what the work did on the site is read below the job and'
                    . ' below the site of it, through the relationships the'
                    . ' modules of the kinds contribute',
            );
    }

    /**
     * the deletion of several jobs, all of them or none
     *
     * @param Closure(): Delete $deleteJobs
     * @param Closure(): Limits $requestLimits
     * @param list<string> $deletionRefusals why else a job stays,
     *                                       as the modules that keep something
     *                                       of it declare it
     */
    public static function batchDelete(
        ApiBuilder $restApi,
        Implementation $permission,
        Closure $deleteJobs,
        Closure $requestLimits,
        array $deletionRefusals,
    ): void {
        $restApi->post(
            self::JOBS_BATCH_DELETE_PATH,
            Implementation::factory(
                static fn(): BatchDeleteHandler
                    => new BatchDeleteHandler($deleteJobs, $requestLimits),
            ),
        )
            ->name('batchDeleteJobs')
            ->body(BodyShape::toMany('jobs'))
            ->responds(ResponseShape::noContent())
            ->permission($permission)
            ->errorResponse(422, sprintf(
                'an id below the first job id, `%s`',
                BatchDeleteHandler::ID_REFUSED,
            ))
            ->errorResponse(409, self::deletionRefused($deletionRefusals))
            ->tag('jobs')
            ->description(
                'deletes the jobs the body names, all of them or none, with'
                    . ' the sites of each and what every module keeps of it.'
                    . ' no job is deleted but by hand',
            );
    }

    /**
     * @param Closure(): Start $startJob
     * @param Closure(): Stop $stopJob
     * @param Closure(): Delete $deleteJobs
     * @param Closure(): Limits $requestLimits
     * @param Closure(): Reader $readJobs
     * @param Fields $fields the fields of a query of sites,
     *                       which the filter of a job names
     * @param JobParameterShapes $shapes the parameters of every kind of job
     * @param list<Relationship> $relationships those the modules contribute
     *                                          to the type
     * @param array<
     *     string,
     *     Closure(): RelatedLoader<covariant object>,
     * > $relatedLoaders the loaders of their linkage, by relationship
     * @param Wordings $wordings the reasons of every module in words
     * @param array<int, string> $errorResponses what the start of a job
     *                                           of a kind may fail with,
     *                                           by status, as the modules
     *                                           that add the kinds declare it
     * @param list<string> $deletionRefusals why else a job stays,
     *                                       as the modules that keep something
     *                                       of it declare it
     */
    public static function jobs(
        Implementation $permission,
        Closure $startJob,
        Closure $stopJob,
        Closure $deleteJobs,
        Closure $requestLimits,
        Closure $readJobs,
        Fields $fields,
        JobParameterShapes $shapes,
        array $relationships,
        array $relatedLoaders,
        Wordings $wordings,
        array $errorResponses,
        array $deletionRefusals,
    ): ResourceType {
        $count = new IntegerCodec(0);
        $type  = ResourceType::make('jobs')
            ->idParameter(PerformStepHandler::JOB_ID)
            ->id(
                new NumberIdCodec(),
                static fn(View $view): string => (string) $view->job->id->value,
            )
            ->only(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
                OperationKind::CreateResource,
                OperationKind::UpdateResource,
                OperationKind::DeleteResource,
            )
            ->attribute(
                Attribute::make('networkId', new IntegerCodec(1))
                    ->accessor(
                        static fn(View $view): int => $view->job->networkId->value,
                    )
                    ->description(
                        'the network whose sites the job runs over;'
                            . ' 1 on a single site',
                    ),
            )
            ->attribute(Attribute::make('parameters', $shapes->codec())
                ->accessor(
                    static fn(View $view): array
                        => $shapes->members($view->job->parameters),
                )
                ->creatable()
                ->required()
                ->description(
                    sprintf(
                        'what the job asks of each site,'
                            . ' one object a kind of job,'
                            . ' told apart by its member `kind`;'
                            . ' a client starts a job of the kinds %s,'
                            . ' and reads a job of any kind',
                        implode(
                            ', ',
                            array_map(
                                static fn(string $kind): string
                                    => '`' . $kind . '`',
                                $shapes->startableKinds(),
                            ),
                        ),
                    ),
                ))
            ->attribute(Attribute::make(
                'siteFilter',
                new NullableCodec(new FilterCodec($fields, 'sites')),
            )
                ->accessor(
                    static fn(View $view): ?Filter
                        => $view->job->parameters->siteFilter,
                )
                ->creatable()
                ->description(
                    'the sites the job covers, as the filter of the sites list'
                        . ' writes them; every site of the network that is not'
                        . ' blocked (`isBlocked` of a site) where it is null.'
                        . ' a kind of job that chooses its sites itself'
                        . ' takes none, and tells here those it chose',
                ))
            ->attribute(Attribute::make('state', new EnumCodec(State::class))
                ->accessor(static fn(View $view): State => $view->job->state)
                ->updatable()
                ->description(sprintf(
                    'where the job stands; `abandoned` while it is running and'
                        . ' no process performs it and no step of it came'
                        . ' for %d seconds; a step takes it on.'
                        . ' a client stops a running job by writing `stopped`,'
                        . ' which is the one value it writes',
                    Policy::SILENCE_SECONDS,
                )))
            ->attribute(Attribute::make(
                'conclusion',
                new EnumCodec(Conclusion::class),
            )
                ->accessor(
                    static fn(View $view): Conclusion => $view->conclusion,
                )
                ->description(
                    '`error` where a site came to an error,'
                        . ' or the job stopped on the lock held by another'
                        . ' process, on a failure or as its network is gone;'
                        . ' `warning` where a site'
                        . ' came to a warning, the operator stopped it,'
                        . ' or it is `abandoned`',
                ))
            ->attribute(Attribute::make('concurrency', new IntegerCodec(1))
                ->accessor(static fn(View $view): int => $view->concurrency)
                ->description(
                    'how many steps of the job may be under way at a time,'
                        . ' as its kind serves its sites',
                ))
            ->attribute(
                Attribute::make('siteCount', $count)
                    ->accessor(
                        static fn(View $view): int => $view->job->siteCount,
                    )
                    ->description('the sites its filter kept when it started'),
            )
            ->attribute(
                Attribute::make('completedCount', $count)->accessor(
                    static fn(View $view): int
                        => $view->job->totals->completedCount,
                ),
            )
            ->attribute(
                Attribute::make('unreachedCount', $count)->accessor(
                    static fn(View $view): int
                        => $view->job->totals->unreachedCount,
                ),
            )
            ->attribute(
                Attribute::make('incompleteCount', $count)->accessor(
                    static fn(View $view): int
                        => $view->job->totals->incompleteCount,
                ),
            )
            ->attribute(
                Attribute::make('finishedCount', $count)
                    ->accessor(
                        static fn(View $view): int
                            => $view->job->totals->finishedCount,
                    )
                    ->description(
                        'the sites whose last call ended them: completed,'
                            . ' not reached, left incomplete or failed;'
                            . ' a site to be called again is not,'
                            . ' so the job went this far through its sites',
                    ),
            )
            ->attribute(
                Attribute::make('entryPoint', new EnumCodec(EntryPoint::class))
                    ->accessor(
                        static fn(View $view): EntryPoint
                            => $view->job->origin->entryPoint,
                    )
                    ->description('where the job came in'),
            )
            ->attribute(
                Attribute::make(
                    'trigger',
                    new NullableCodec(new EnumCodec(Trigger::class)),
                )->accessor(
                    static fn(View $view): ?Trigger
                        => $view->job->origin->trigger,
                ),
            )
            ->attribute(
                Attribute::make('userId', new IntegerCodec(0))
                    ->accessor(
                        static fn(View $view): int
                            => $view->job->origin->userId,
                    )
                    ->description('who started it, 0 for no one'),
            )
            ->attribute(
                Attribute::make(
                    'userName',
                    new NullableCodec(new StringCodec()),
                )
                    ->accessor(
                        static fn(View $view): ?string
                            => UserName::of($view->job->origin->userId),
                    )
                    ->description(
                        'the name WordPress shows for who started it;'
                            . ' null for no one and for a user deleted since',
                    ),
            )
            ->attribute(
                Attribute::make(
                    'stopCause',
                    new NullableCodec(new EnumCodec(StopCause::class)),
                )->accessor(
                    static fn(View $view): ?StopCause
                        => $view->job->stoppage?->cause,
                ),
            )
            ->attribute(
                Attribute::make(
                    'stopReason',
                    new NullableCodec(new StringCodec()),
                )
                    ->accessor(
                        static fn(View $view): ?string
                            => self::stopReason($view->job, $wordings),
                    )
                    ->description(
                        'why the job stopped beside `stopCause`,'
                            . ' in the locale of the request: what failed,'
                            . ' or who holds the lock; null where the cause'
                            . ' tells it all: an operator who stopped it,'
                            . ' or a network that is gone',
                    ),
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make('startTime', new DateTimeCodec())
                    ->accessor(
                        static fn(View $view): DateTimeImmutable
                            => $view->job->startTime,
                    ),
                JobFields::startTime(),
            ))
            ->attribute(
                Attribute::make('activityTime', new DateTimeCodec())
                    ->accessor(
                        static fn(View $view): DateTimeImmutable
                            => $view->job->activityTime,
                    )
                    ->description('when a step last recorded something'),
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'finishTime',
                    new NullableCodec(new DateTimeCodec()),
                )
                    ->accessor(
                        static fn(View $view): ?DateTimeImmutable
                            => $view->job->finishTime,
                    )
                    ->description(
                        'null for a job that never finished,'
                            . ' a running one and an abandoned one;'
                            . ' the filter `@null` keeps those,'
                            . ' or the finished ones',
                    ),
                JobFields::finishTime(),
            ))
            ->relationship(ToMany::make('sites', 'jobSites')
                ->only(OperationKind::FetchRelated)
                ->notIncludable()
                ->notFilterable()
                ->description(
                    'the sites the job reached and what it came to on each, in'
                        . ' the order the job claimed them,'
                        . ' or the latest first',
                ));

        foreach ($relationships as $relationship) {
            $type->relationship($relationship);
        }

        foreach ($errorResponses as $status => $description) {
            $type->errorResponse(
                OperationKind::CreateResource,
                $status,
                $description,
            );
        }

        return $type
            ->reader(
                Implementation::factory(
                    static fn(): JobStore => new JobStore($readJobs),
                ),
            )
            ->loader(
                Implementation::factory(
                    static fn(): JobStore => new JobStore($readJobs),
                ),
            )
            ->relatedLoader(
                Implementation::factory(
                    static fn(): JobRelatedLoader
                        => new JobRelatedLoader($relatedLoaders),
                ),
            )
            ->creator(
                Implementation::factory(
                    static fn(): Creator
                        => new Creator($startJob, $readJobs, $shapes),
                ),
            )
            ->updater(
                Implementation::factory(
                    static fn(): Updater => new Updater($stopJob, $readJobs),
                ),
            )
            ->deleter(
                Implementation::factory(
                    static fn(): Deleter
                        => new Deleter($deleteJobs, $requestLimits),
                ),
            )
            ->permission(OperationKind::FetchCollection, $permission)
            ->permission(OperationKind::FetchResource, $permission)
            ->permission(OperationKind::FetchRelated, $permission)
            ->permission(OperationKind::CreateResource, $permission)
            ->permission(OperationKind::UpdateResource, $permission)
            ->permission(OperationKind::DeleteResource, $permission)
            ->errorResponse(
                OperationKind::DeleteResource,
                409,
                self::deletionRefused($deletionRefusals),
            )
            ->errorResponse(OperationKind::CreateResource, 422, sprintf(
                'a site filter sent for a kind that chooses its sites itself, `%s`, or sites and parameters that take more than a job keeps, `%s`',
                Creator::SITE_FILTER_REFUSED,
                ParametersTooLargeMapper::CODE,
            ))
            ->errorResponse(
                OperationKind::UpdateResource,
                404,
                sprintf(self::JOB_GONE, NotFoundMapper::CODE),
            )
            ->errorResponse(
                OperationKind::UpdateResource,
                422,
                sprintf(
                    'a state other than `stopped`, `%s`',
                    Updater::STATE_REFUSED,
                ),
            )
            ->defaultSort('-id')
            ->description(
                sprintf(
                    'a job over the sites a filter keeps,'
                        . ' as one person or the Mihratsiia core asked for it,'
                        . ' which its client steps a site at a time (`POST %s`)'
                        . ' and every administrator sees;'
                        . ' a job is kept until it is deleted, one at a time or'
                        . ' several (`POST %s`), with its sites and what every'
                        . ' module keeps of it',
                    self::JOB_STEP_PATH,
                    self::JOBS_BATCH_DELETE_PATH,
                ),
            );
    }

    /**
     * @param Closure(): Reader $readJobs
     * @param list<Relationship> $relationships those the modules contribute
     *                                          to the type
     * @param array<
     *     string,
     *     Closure(): RelatedLoader<covariant object>,
     * > $relatedLoaders the loaders of their linkage, by relationship
     * @param Wordings $wordings the reasons of every module in words
     */
    public static function jobSites(
        Implementation $permission,
        Closure $readJobs,
        array $relationships,
        array $relatedLoaders,
        Wordings $wordings,
    ): ResourceType {
        $store = Implementation::factory(
            static fn(): JobSiteStore => new JobSiteStore($readJobs),
        );
        $type = ResourceType::make('jobSites')
            ->idParameter('jobSiteId')
            ->id(
                new PairIdCodec(),
                static fn(JobSite $site): string
                    => PairIdCodec::of($site->jobId->value, $site->id->value),
            )
            ->except(
                OperationKind::FetchCollection,
                OperationKind::FetchResource,
            )
            ->attribute(
                Attribute::make(
                    'state',
                    new EnumCodec(JobSiteState::class),
                )->accessor(
                    static fn(JobSite $site): JobSiteState => $site->state,
                ),
            )
            ->attribute(QueryableAttribute::of(
                Attribute::make(
                    'conclusion',
                    new NullableCodec(new EnumCodec(Conclusion::class)),
                )
                    ->accessor(
                        static fn(JobSite $site): ?Conclusion
                            => $site->conclusion,
                    )
                    ->description(
                        'what the site came to when its last call ended;'
                            . ' null while its first call runs.'
                            . ' the filter keeps the sites of the conclusions'
                            . ' it names, `{"conclusion": {"@in": ["error",'
                            . ' "warning"]}}` those with a problem,'
                            . ' and `@null` those whose first call runs',
                    ),
                JobSiteFields::conclusion(),
            ))
            ->attribute(Attribute::make(
                'callCount',
                new IntegerCodec(1),
            )
                ->accessor(static fn(JobSite $site): int => $site->callCount)
                ->description(
                    'how often the job called the site: a site whose work'
                        . ' was not done is called again, as long as its calls'
                        . ' move that work on',
                ))
            ->attribute(
                Attribute::make('reason', new NullableCodec(new StringCodec()))
                    ->accessor(
                        static fn(JobSite $site): ?string
                            => self::siteReason($site, $wordings),
                    )
                    ->description(
                        'why no process of the site served the call,'
                            . ' why the call failed, or why the site was left'
                            . ' incomplete, in the locale of the request',
                    ),
            )
            ->attribute(
                Attribute::make('startTime', new DateTimeCodec())->accessor(
                    static fn(JobSite $site): DateTimeImmutable
                        => $site->startTime,
                ),
            )
            ->attribute(
                Attribute::make(
                    'finishTime',
                    new NullableCodec(new DateTimeCodec()),
                )->accessor(
                    static fn(JobSite $site): ?DateTimeImmutable
                        => $site->finishTime,
                ),
            )
            ->relationship(ToOne::make('job', 'jobs')
                ->relatedId(
                    static fn(JobSite $site): string
                        => (string) $site->jobId->value,
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notIncludable()
                ->notFilterable()
                ->notSortable()
                ->description('the job that reached the site'))
            ->relationship(ToOne::make('site', 'sites')
                ->relatedId(
                    static fn(JobSite $site): string
                        => (string) $site->id->value,
                )
                ->except(
                    OperationKind::FetchRelated,
                    OperationKind::FetchRelationship,
                )
                ->notFilterable()
                ->notSortable()
                ->description(
                    'the site the job reached, included as the network holds'
                        . ' it; one the network no longer has keeps its'
                        . ' identifier and is not included',
                ));

        foreach ($relationships as $relationship) {
            $type->relationship($relationship);
        }

        return $type
            ->reader($store)
            ->loader($store)
            ->relatedLoader(
                Implementation::factory(
                    static fn(): JobRelatedLoader
                        => new JobRelatedLoader($relatedLoaders),
                ),
            )
            ->permission(OperationKind::FetchRelated, $permission)
            ->description(
                'a site one job reached and what it came to there;'
                    . ' read below the job, through its relationship `sites`.'
                    . ' its id joins the id of the job and that of the site:'
                    . ' `12~3` is site 3 of job 12',
            );
    }

    /**
     * the reason the site keeps, in words; none where it keeps none
     */
    private static function siteReason(
        JobSite $site,
        Wordings $wordings,
    ): ?string {
        if (null === $site->reason) {
            return null;
        }

        return $wordings->of($site->reason);
    }

    /**
     * why the job stopped beside its cause, in words;
     * none where it did not stop or the cause tells it all
     */
    private static function stopReason(Job $job, Wordings $wordings): ?string
    {
        if (! $job->stoppage instanceof ExplainedStoppage) {
            return null;
        }

        return $wordings->of($job->stoppage->reason);
    }

    /**
     * the conflict a deletion of jobs answers where a job stays,
     * or another process holds the lock
     *
     * @param list<string> $refusals why else a job stays
     */
    private static function deletionRefused(array $refusals): string
    {
        return sprintf(
            'a job stays, `%s`, one error for each reason, with the job in'
                . ' `meta.job` and the code of the reason in `meta.reason`: %s;'
                . ' or another process holds the lock, `%s`: a request, whose'
                . ' time the server limits, does not wait for it,'
                . ' so the client asks again',
            DeletionRefusedMapper::CODE,
            implode(', or ', [
                'no job has the id',
                'a step of it may still be under way',
                ...$refusals,
            ]),
            LockHeldMapper::CODE,
        );
    }
}
