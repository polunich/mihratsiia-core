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
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\JobParameterShapes;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters\RunJobParametersShape;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters\StartableRunJobParametersShape;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\RollBack\JobRollbackRefusedMapper;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\JobCountsStore;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Runs\RunStore;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\InvalidExtensionMapper;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\SiteRead;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\Relationship;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToMany;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Declaration\ToOne;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\RelatedLoader;

/**
 * @internal what the ledger adds to the types `jobs` and `jobSites`,
 *           which the module of the jobs declares, and to the routes of a job
 */
final class JobContribution
{
    private function __construct() {}

    /**
     * what the ledger reads below a job, the relationships it contributes
     * to the type `jobs`
     *
     * @return list<Relationship>
     */
    public static function relationships(): array
    {
        return [
            self::countsRelationship(
                'what the runs of the job came to,'
                    . ' summed over its sites; null for a job none of whose'
                    . ' runs finished, and for a check, which makes no run',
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
    public static function siteRelationships(): array
    {
        $notEnded = sprintf(
            JobRollbackRefusedMapper::DESCRIPTION,
            JobRollbackRefusedMapper::CODE,
        );

        return [
            self::countsRelationship(
                'what the runs of the job came to on the site;'
                    . ' null where none of them finished there',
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
            SiteRead::of(
                ToMany::make('rollbackMigrations', 'rollbackMigrations'),
                $notEnded,
            )
                ->description(
                    'the migrations a rollback of the whole job would undo'
                        . ' of those its runs on the site applied: the ones'
                        . ' of the site, which the rollback undoes with those'
                        . ' of every other site, then the ones of the'
                        . ' installation and of the network, which it undoes'
                        . ' once no site has any left. the sites of the job'
                        . ' together tell everything it would undo',
                ),
            SiteRead::of(
                ToMany::make('rollbackRefusals', 'rollbackRefusals'),
                $notEnded,
            )
                ->description(
                    'why a rollback of the whole job would refuse, by what'
                        . ' its runs on the site applied: one refusal'
                        . ' on any site of the job keeps it from undoing'
                        . ' any migration',
                ),
        ];
    }

    /**
     * @param Closure(): RunReader $runReader
     *
     * @return array<string, Closure(): RelatedLoader<covariant object>>
     */
    public static function relatedLoaders(Closure $runReader): array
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
    public static function siteRelatedLoaders(Closure $runReader): array
    {
        return [
            'migrationCounts' => static fn(): JobCountsStore
                => JobCountsStore::ofJobSites($runReader()),
        ];
    }

    /**
     * the runs the relationships `migrationRuns` of a job
     * and of a site of a job point at: those the job asked for,
     * on every site and on the one site (`RunStore`)
     *
     * @return array<string, array<string, Closure(string): RunScope>>
     */
    public static function runScopes(): array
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
     * registers the parameters of the ledger's kinds of job,
     * as the attribute `parameters` of a job writes them
     *
     * @param Closure(): PrepareMigrateRun $prepareMigrateRun
     * @param Closure(): PrepareNetworkMigrateRun $prepareNetworkMigrateRun
     * @param Closure(): PrepareRepair $prepareRepair
     * @param Closure(): PrepareNetworkRepair $prepareNetworkRepair
     */
    public static function addParameterShapes(
        JobParameterShapes $shapes,
        Closure $prepareMigrateRun,
        Closure $prepareNetworkMigrateRun,
        Closure $prepareRepair,
        Closure $prepareNetworkRepair,
    ): void {
        $shapes->register(StartableRunJobParametersShape::check());
        $shapes->register(
            StartableRunJobParametersShape::migrate($prepareMigrateRun),
        );
        $shapes->register(
            StartableRunJobParametersShape::migrateNetwork(
                $prepareNetworkMigrateRun,
            ),
        );
        $shapes->register(
            StartableRunJobParametersShape::repair($prepareRepair),
        );
        $shapes->register(
            StartableRunJobParametersShape::repairNetwork($prepareNetworkRepair),
        );
        $shapes->register(RunJobParametersShape::rollBack());
        $shapes->register(RunJobParametersShape::rollBackJob());
        $shapes->register(RunJobParametersShape::rollBackNetwork());
        $shapes->register(RunJobParametersShape::handOver());
        $shapes->register(RunJobParametersShape::forget());
    }

    /**
     * what a start or a step of a job of these kinds may fail with, by status
     *
     * @return array<int, string>
     */
    public static function errorResponses(): array
    {
        return [
            InvalidExtensionMapper::STATUS => sprintf(
                InvalidExtensionMapper::DESCRIPTION,
                InvalidExtensionMapper::CODE,
            )
                . '; the same code refuses the start of a job that names'
                . ' an extension while none of the sites it covers is known'
                . ' to run it, or to register it where the job is a repair'
                . ' or one of the network: the detail names a site that does,'
                . ' where one is known. WP-CLI checks the other sites'
                . ' before it refuses, which takes longer than a request'
                . ' may: a client performs a job of the kind `'
                . CheckParameters::KIND
                . '` and starts the refused one again',
        ];
    }

    /**
     * why a job stays for what the ledger keeps of it (`RunDeletionRefusals`)
     *
     * @return list<string>
     */
    public static function deletionRefusals(): array
    {
        return [
            'a row of the ledger names a run of it',
            'a rollback of another job undid a run of it',
            'a run of it is the latest',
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
}
