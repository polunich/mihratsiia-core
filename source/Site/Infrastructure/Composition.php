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

namespace Polunich\Mihratsiia\Core\Site\Infrastructure;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Composition as SharedComposition;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\Schema;
use Polunich\Mihratsiia\Core\Site\Application\Forget;
use Polunich\Mihratsiia\Core\Site\Application\NewSites;
use Polunich\Mihratsiia\Core\Site\Application\Serve;
use Polunich\Mihratsiia\Core\Site\Application\ServeHere;
use Polunich\Mihratsiia\Core\Site\Application\ServeSentCall;
use Polunich\Mihratsiia\Core\Site\Domain\Processes;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Cli\ChildProcesses;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Cli\Launcher;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Cli\ProcessLauncher;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Cli\ServeCommand;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Loopback\Endpoint;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Loopback\Keys;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Loopback\RemoteProcesses;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Codec;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;

/**
 * the objects of `Site` for one process,
 * each built once over those of `Shared`:
 * the schema of the sites, the sites, the processes of the other sites
 * as this process reaches them with the keys of loopback calls,
 * the use cases, and where the modules register what they add:
 * the handlers that serve their kinds of call in this process (`serveHere`),
 * the codecs that carry them to another (`codec`),
 * and the sources of the fields they add to a query of sites (`fieldSources`)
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
    private const string COMPATIBLE_CORE_VERSION = '1.0.0-rc.1';

    /**
     * the word the command of `serveCommand()` is registered by,
     * below the namespace of WP-CLI that `forWpCli()` is given
     */
    public const string SERVE_COMMAND = ServeCommand::NAME;

    public Schema $schema;

    /**
     * where each field of a query of sites comes from: the sites' own,
     * and those the modules register
     */
    public FieldSources $fieldSources;

    public SiteDirectory $directory;

    public ServeHere $serveHere;

    /**
     * the side of the process of a site: a call another process sent it
     */
    public ServeSentCall $serveSentCall;

    public Codec $codec;

    public NewSites $newSites;

    public Serve $serve;

    public Forget $forget;

    /**
     * the keys of loopback calls, issued by `RemoteProcesses`
     * and taken by `Endpoint`
     */
    public Keys $loopbackKeys;

    /**
     * @param Fields $fields every field a query of sites knows,
     *                       each of which a source must give once
     *                       every module registered (`FieldSources::verify()`)
     * @param Closure(
     *     SiteDirectory,
     *     Keys,
     *     Codec,
     * ): Processes $processes the processes of the other sites over the sites,
     *                         the keys of loopback calls and the wire
     */
    private function __construct(
        SharedComposition $shared,
        public Fields $fields,
        Closure $processes,
    ) {
        $connection = $shared->connection;
        $sites      = $shared->sites;

        $this->schema = new Schema(
            $connection,
            $shared->networkLock,
            $shared->processLimits,
            $shared->schemaVersions,
            $shared->databaseServer,
            $shared->coreVersion,
            QualifiedName::PLATFORM_NAMESPACE,
            'site',
            self::SCHEMA_VERSION,
            self::COMPATIBLE_CORE_VERSION,
            [Keys::table($connection)],
        );

        $this->fieldSources = new FieldSources();
        $this->fieldSources->register(WpdbSiteDirectory::source());

        $this->directory = new WpdbSiteDirectory(
            $connection,
            $shared->coreTables,
            $this->fieldSources,
            $sites,
            $shared->networks,
        );
        $this->codec        = new Codec();
        $this->loopbackKeys = new Keys(
            $connection,
            $this->schema,
            $shared->clock,
            $this->codec,
        );
        $this->serveHere = new ServeHere($sites);
        $this->newSites  = new NewSites();
        $this->serve     = new Serve(
            $this->serveHere,
            $processes($this->directory, $this->loopbackKeys, $this->codec),
            $sites,
            $shared->networks,
            $this->newSites,
            $shared->integrationEvents,
        );
        $this->serveSentCall = new ServeSentCall(
            $this->serveHere,
            $shared->networks,
            $sites,
        );
        $this->forget = new Forget($shared->integrationEvents);
    }

    /**
     * a process of a web request, which reaches the other sites
     * by loopback requests
     *
     * @param non-falsy-string $routeNamespace the namespace of the REST API
     *                                         the loopback route
     *                                         is registered on
     */
    public static function forWebRequests(
        SharedComposition $shared,
        Fields $fields,
        string $routeNamespace,
    ): self {
        $sites  = $shared->sites;
        $logger = $shared->logger;

        return new self(
            $shared,
            $fields,
            static fn(
                SiteDirectory $directory,
                Keys $keys,
                Codec $codec,
            ): Processes
                => new RemoteProcesses(
                    $keys,
                    $sites,
                    $routeNamespace,
                    $codec,
                    $logger,
                ),
        );
    }

    /**
     * a process of WP-CLI, which reaches the other sites by WP-CLI
     * processes of theirs
     *
     * @param string $commandNamespace the namespace of WP-CLI the command
     *                                 of `serveCommand()` is registered in
     */
    public static function forWpCli(
        SharedComposition $shared,
        Fields $fields,
        string $commandNamespace,
        Launcher $launcher = new ProcessLauncher(),
    ): self {
        return new self(
            $shared,
            $fields,
            static fn(
                SiteDirectory $directory,
                Keys $keys,
                Codec $codec,
            ): Processes
                => new ChildProcesses(
                    $launcher,
                    $directory,
                    $commandNamespace,
                    $codec,
                ),
        );
    }

    /**
     * removes what the module keeps: its table, the keys of loopback calls,
     * with the version of its schema
     *
     * @throws DatabaseException
     */
    public function dropTables(): void
    {
        $this->schema->drop();
    }

    /**
     * the loopback route of this process, built before anything is composed:
     * a request registers it whether or not a call comes
     *
     * @param Closure(): Keys $keys
     * @param Closure(): ServeSentCall $serveSentCall
     * @param SiteId $siteId the site of this process
     * @param non-falsy-string $routeNamespace
     * @param Closure(): Limits $requestLimits
     * @param Closure(): Codec $codec
     */
    public static function loopbackEndpoint(
        Closure $keys,
        Closure $serveSentCall,
        SiteId $siteId,
        string $routeNamespace,
        Closure $requestLimits,
        LoggerInterface $logger,
        Closure $codec,
    ): Endpoint {
        return new Endpoint(
            $keys,
            $serveSentCall,
            $siteId,
            $routeNamespace,
            $requestLimits,
            $logger,
            $codec,
        );
    }

    /**
     * `wp mihratsiia serve`, built before anything is composed:
     * the command is registered whether or not it runs
     *
     * @param Closure(): ServeSentCall $serveSentCall
     * @param Closure(): Codec $codec
     */
    public static function serveCommand(
        Closure $serveSentCall,
        Closure $codec,
    ): ServeCommand {
        return new ServeCommand($serveSentCall, $codec);
    }
}
