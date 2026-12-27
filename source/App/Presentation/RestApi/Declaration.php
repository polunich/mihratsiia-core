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

namespace Polunich\Mihratsiia\Core\App\Presentation\RestApi;

use Closure;
use Polunich\Mihratsiia\Core\App\Application\CopyView;
use Polunich\Mihratsiia\Core\App\Application\ReadCopies;
use Polunich\Mihratsiia\Core\App\Domain\Standing;
use Polunich\Mihratsiia\Core\App\Presentation\Wording;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Declaration as JobDeclaration;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\DeletionRefusedMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\NotFoundMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\ParametersTooLargeMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Errors\PerformedElsewhereMapper;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\PlanNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PlanNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Declaration as LedgerDeclaration;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\InvalidExtensionMapper;
use Polunich\Mihratsiia\Core\Shared\Application\CurrentUser;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\LockHeldMapper;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\NumberIdCodec;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Site\Presentation\RestApi\Declaration as SiteDeclaration;
use Polunich\Mihratsiia\Core\Site\Presentation\RestApi\UnreachedMapper;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\ApiBuilder;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Attribute;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ResourceType;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\JsonApi;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\NamingPolicy;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;

/**
 * the REST API of the core, JSON:API on `mihratsiia/v1`:
 * the types and the routes of every module as one contract.
 * the declaration calls no function of wordpress,
 * so `wp-jsonapi openapi build` writes the contract from it without loading
 * wordpress; the stores and handlers are built when a request needs them.
 * a process registers the extensions of its own site's code,
 * so what another site holds is read and changed by a process of that site,
 * reached by a loopback request.
 *
 * what belongs to a site, a job or a run is read below it,
 * through a relationship of the type (JSON:API, related resource links):
 * the types `migrations`, `migrationRefusals`, `migrationSiteOverviews`,
 * `jobSites` and `migrationOutcomes` have no collection of their own.
 * a key of a record to another type is a to-one relationship,
 * as JSON:API asks of one, linked from the record without a load
 * and with no route of its own; no relationship opens a filter,
 * a sort or an include its reader does not serve.
 *
 * every status the core's code gives, rather than the library's checks,
 * is declared where it arises, with what it means there
 */
final class Declaration
{
    public const string ROUTE_NAMESPACE = 'mihratsiia/v1';

    private function __construct() {}

    /**
     * the types of every module, then the routes of each,
     * in the order the contract lists them
     *
     * @param string $version the core's version,
     *                        which the contract carries
     * @param UseCases $useCases what a request calls, resolved when it needs it
     * @param Closure(): CurrentUser $currentUser who calls; the REST API serves
     *                                            the operator alone
     * @param LoggerInterface $logger where the throwable behind a 5xx is told,
     *                                the core's one log
     * @param Fields $fields every field a query of sites knows,
     *                       which the sites and a job's filter open
     * @param Wordings $wordings the reasons of every module in words
     */
    public static function define(
        string $version,
        UseCases $useCases,
        Closure $currentUser,
        LoggerInterface $logger,
        Fields $fields,
        Wordings $wordings,
    ): ApiBuilder {
        $permission = Implementation::instance(
            new OperatorPermission($currentUser),
        );
        $shapes = self::jobParameterShapes(
            $useCases->planNetworkMigrateRun,
            $useCases->planNetworkRepair,
        );

        $restApi = JsonApi::api(
            name: 'mihratsiia',
            version: $version,
            restNamespace: self::ROUTE_NAMESPACE,
        );

        $restApi->namingPolicy(NamingPolicy::CamelCase)
            ->resource(
                LedgerDeclaration::migrations(
                    LedgerDeclaration::migrationReader($useCases->gatherStatus),
                ),
            )
            ->resource(LedgerDeclaration::refusals($useCases->gatherStatus))
            ->resource(
                SiteDeclaration::sites(
                    $permission,
                    $useCases->siteDirectory,
                    $fields,
                    LedgerDeclaration::siteRelationships(),
                    LedgerDeclaration::siteRelatedLoaders(
                        $useCases->readStatusSummaries,
                        $useCases->readSiteOverview,
                    ),
                ),
            )
            ->resource(LedgerDeclaration::statusSummaries())
            ->resource(LedgerDeclaration::siteOverviews())
            ->resource(LedgerDeclaration::networkOverviews())
            ->resource(JobDeclaration::jobs(
                $permission,
                $useCases->startJob,
                $useCases->stopJob,
                $useCases->deleteJobs,
                $useCases->requestLimits,
                $useCases->readJobs,
                $fields,
                $shapes,
                LedgerDeclaration::jobRelationships(),
                LedgerDeclaration::jobRelatedLoaders($useCases->runReader),
                $wordings,
                LedgerDeclaration::jobErrorResponses(),
                LedgerDeclaration::jobDeletionRefusals(),
            ))
            ->resource(
                JobDeclaration::jobSites(
                    $permission,
                    $useCases->readJobs,
                    LedgerDeclaration::jobSiteRelationships(),
                    LedgerDeclaration::jobSiteRelatedLoaders(
                        $useCases->runReader,
                    ),
                    $wordings,
                ),
            )
            ->resource(LedgerDeclaration::jobCounts())
            ->resource(LedgerDeclaration::jobSiteCounts())
            ->resource(
                LedgerDeclaration::runs(
                    $permission,
                    $useCases->runReader,
                    [
                        ...LedgerDeclaration::siteRunScopes(),
                        ...LedgerDeclaration::jobRunScopes(),
                    ],
                ),
            )
            ->resource(LedgerDeclaration::outcomes($useCases->runReader))
            ->resource(self::coreCopies($permission, $useCases->readCopies))
            ->exceptionMapper(new UnreachedMapper())
            ->exceptionMapper(new InvalidExtensionMapper($wordings))
            ->exceptionMapper(new NotFoundMapper())
            ->exceptionMapper(new PerformedElsewhereMapper())
            ->exceptionMapper(new ParametersTooLargeMapper())
            ->exceptionMapper(new DeletionRefusedMapper($wordings))
            ->exceptionMapper(new LockHeldMapper($wordings))
            ->contentLanguage(new WordPressContentLanguage())
            ->logger($logger);

        LedgerDeclaration::networkOverview(
            $restApi,
            $permission,
            $useCases->readNetworkOverview,
            $useCases->readNetworkStatus,
        );
        JobDeclaration::step(
            $restApi,
            $permission,
            $useCases->performJobStep,
            $useCases->requestLimits,
            $shapes,
            $wordings,
            LedgerDeclaration::jobErrorResponses(),
        );
        JobDeclaration::batchDelete(
            $restApi,
            $permission,
            $useCases->deleteJobs,
            $useCases->requestLimits,
            LedgerDeclaration::jobDeletionRefusals(),
        );

        return $restApi;
    }

    /**
     * the copies of the core on the site of the request, a collection alone:
     * a copy is named by its number in the order the copies registered,
     * which only that process tells
     *
     * @param Implementation $permission the operator alone
     * @param Closure(): ReadCopies $readCopies
     */
    private static function coreCopies(
        Implementation $permission,
        Closure $readCopies,
    ): ResourceType {
        return ResourceType::make('coreCopies')
            ->idParameter('coreCopyId')
            ->id(
                new NumberIdCodec(),
                static fn(NumberedRecord $copy): string
                    => (string) $copy->number,
            )
            ->only(OperationKind::FetchCollection)
            ->permission(OperationKind::FetchCollection, $permission)
            ->reader(
                Implementation::factory(
                    static fn(): CopyStore => new CopyStore($readCopies),
                ),
            )
            ->attribute(
                Attribute::make('version', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): string
                                => $view->copy->version,
                        ),
                    )
                    ->description('the version of the copy'),
            )
            ->attribute(
                Attribute::make('standing', new EnumCodec(Standing::class))
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): Standing
                                => $view->standing,
                        ),
                    )
                    ->description(
                        '`selected`, the copy that runs; `prefixed`, a copy'
                            . ' a tool moved into another namespace, which'
                            . ' never runs; `needs a newer php` and'
                            . ' `needs a newer wordpress`, a copy whose minimum'
                            . ' the site does not meet; `superseded`, a copy'
                            . ' the site could run, as new as the selected one'
                            . ' or older; `registered late`, a newer copy'
                            . ' loaded after the selection, which runs from the'
                            . ' next process',
                    ),
            )
            ->attribute(
                Attribute::make('standingLabel', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): string
                                => Wording::of($view->standing),
                        ),
                    )
                    ->description(
                        'what the selection made of the copy,'
                            . ' in the locale of the request',
                    ),
            )
            ->attribute(
                Attribute::make('directory', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): string
                                => $view->copy->directory,
                        ),
                    )
                    ->description(
                        'where the copy is, inside the plugin or theme'
                            . ' that bundles it',
                    ),
            )
            ->attribute(
                Attribute::make('namespace', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): string
                                => $view->copy->namespace,
                        ),
                    )
                    ->description('the namespace of its classes'),
            )
            ->attribute(
                Attribute::make('requiredPhpVersion', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): string
                                => $view->copy->requiredPhpVersion,
                        ),
                    )
                    ->description('the lowest PHP the copy runs on'),
            )
            ->attribute(
                Attribute::make('requiredWordPressVersion', new StringCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): string
                                => $view->copy->requiredWordPressVersion,
                        ),
                    )
                    ->description('the lowest WordPress the copy runs on'),
            )
            ->attribute(
                Attribute::make('canUseTables', new BooleanCodec())
                    ->accessor(
                        NumberedRecord::reading(
                            static fn(CopyView $view): bool
                                => $view->canUseTables,
                        ),
                    )
                    ->description(
                        'false for a copy older than the lowest version'
                            . ' of the core its tables need:'
                            . ' where the site runs it, the core refuses'
                            . ' to use them; true for any other copy,'
                            . ' and for every copy where no tables were made',
                    ),
            )
            ->description(
                'one copy of the core on the site of the request, as the'
                    . ' process that serves it sees them: each plugin and theme'
                    . ' that installs the core through Composer bundles one,'
                    . ' and the site runs the newest it can run. Composer runs'
                    . ' the registration of a version once in a process, so a'
                    . ' version that several plugins or themes bundle'
                    . ' unprefixed is one copy, with the directory of the one'
                    . ' WordPress loads first; the copies are numbered in the'
                    . ' order they registered',
            );
    }

    /**
     * the shape of the parameters of each kind of job of every module,
     * by which the REST API reads a job and starts one;
     * declared without calling wordpress, as the REST API is,
     * so it is checked against the kinds of job a composition holds
     * where both are at hand (`JobParameterShapes::verify()`)
     *
     * @param Closure(): PlanNetworkMigrateRun $planNetworkMigrateRun
     * @param Closure(): PlanNetworkRepair $planNetworkRepair
     */
    public static function jobParameterShapes(
        Closure $planNetworkMigrateRun,
        Closure $planNetworkRepair,
    ): JobParameterShapes {
        $shapes = new JobParameterShapes();

        LedgerDeclaration::addJobParameterShapes(
            $shapes,
            $planNetworkMigrateRun,
            $planNetworkRepair,
        );

        return $shapes;
    }
}
