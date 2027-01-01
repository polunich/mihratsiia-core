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

namespace Polunich\Mihratsiia\Core\Seed\Infrastructure;

use Polunich\Mihratsiia\Core\Job\Infrastructure\Composition as JobComposition;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Composition as LedgerComposition;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Composition as MigrationComposition;
use Polunich\Mihratsiia\Core\Seed\Application\CreateSeedFile;
use Polunich\Mihratsiia\Core\Seed\Application\ReadOutcomes;
use Polunich\Mihratsiia\Core\Seed\Application\ReadRefusals;
use Polunich\Mihratsiia\Core\Seed\Application\ReadSeeds;
use Polunich\Mihratsiia\Core\Seed\Application\Run\PrepareSeedRun;
use Polunich\Mihratsiia\Core\Seed\Application\Run\RunSeed;
use Polunich\Mihratsiia\Core\Seed\Application\Run\RunSeeds;
use Polunich\Mihratsiia\Core\Seed\Application\Run\SeedCallHandler;
use Polunich\Mihratsiia\Core\Seed\Domain\Area;
use Polunich\Mihratsiia\Core\Seed\Domain\Environment;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedJobKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Composition as SharedComposition;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Composition as SiteComposition;

/**
 * the objects of `Seed` for one process, each built once
 * over those of the modules below it: the schema of the outcomes
 * and of the refusals, and the use cases. it registers with `Site` what serves
 * and carries its kind of call, and with `Job` its kind of job
 */
final readonly class Composition
{
    /**
     * the version of the tables as this code creates them;
     * a release that changes a table raises it, with the upgrade that takes
     * the tables of the version before to it (`Schema`)
     */
    private const int SCHEMA_VERSION = 1;

    /**
     * the lowest version of the core that may use the tables at this version;
     * an upgrade that changes what older code reads or writes raises it
     * to the major version that brings the upgrade (`Schema`),
     * the first pre-release of it where one came before
     */
    private const string COMPATIBLE_CORE_VERSION = '1.0.0-rc.3';

    public Schema $schema;

    public Environment $environment;

    public ReadSeeds $readSeeds;

    public PrepareSeedRun $prepareSeedRun;

    public ReadOutcomes $readOutcomes;

    public ReadRefusals $readRefusals;

    public CreateSeedFile $createSeedFile;

    public function __construct(
        SharedComposition $shared,
        MigrationComposition $migration,
        SiteComposition $site,
        JobComposition $job,
        LedgerComposition $ledger,
    ) {
        $connection = $shared->connection;

        $this->schema = new Schema(
            $connection,
            $shared->networkLock,
            $shared->processLimits,
            $shared->schemaVersions,
            $shared->databaseServer,
            $shared->coreVersion,
            Area::NAMESPACE_NAME,
            'seed',
            self::SCHEMA_VERSION,
            self::COMPATIBLE_CORE_VERSION,
            [
                WpdbOutcomes::table($connection),
                WpdbRefusals::table($connection),
            ],
            referencedSchemas: [$job->schema],
        );

        $outcomes = new WpdbOutcomes(
            $connection,
            $this->schema,
            $shared->unitOfWork,
        );
        $refusals = new WpdbRefusals(
            $connection,
            $this->schema,
            $shared->unitOfWork,
        );
        $this->environment = new WordPressEnvironment();
        $this->readSeeds   = new ReadSeeds(
            $migration->registry,
            $migration->files,
            $migration->presences,
            $ledger->findUnmigratedExtensions,
            $shared->sites,
            $shared->networks,
        );
        $this->prepareSeedRun = new PrepareSeedRun(
            $this->environment,
            $ledger->requireExtensionSites,
        );
        $this->readOutcomes   = new ReadOutcomes($job->jobs, $outcomes);
        $this->readRefusals   = new ReadRefusals($job->jobs, $refusals);
        $this->createSeedFile = new CreateSeedFile(
            $migration->registry,
            $migration->files,
        );

        $site->serveHere->register(new SeedCallHandler(new RunSeeds(
            $migration->registry,
            $migration->files,
            $migration->presences,
            $ledger->findUnmigratedExtensions,
            $outcomes,
            $refusals,
            new RunSeed(
                $outcomes,
                $migration->callAtTarget,
                $migration->takeSteps,
                $shared->clock,
            ),
            $shared->networkLock,
            $shared->installationLock,
            $shared->sites,
            $shared->networks,
            $shared->monotonicClock,
        )));
        $site->codec->register(new SeedCallCodec());

        $job->kinds->register(new SeedJobKind());
        $job->parameters->register(new SeedParametersCodec());
    }

    /**
     * removes what the module keeps: its tables and the version of their schema
     *
     * @throws DatabaseException
     */
    public function dropTables(): void
    {
        $this->schema->drop();
    }
}
