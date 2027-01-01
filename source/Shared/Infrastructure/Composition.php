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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Application\CurrentUser;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\IntegrationEventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\MonotonicClock;
use Polunich\Mihratsiia\Core\Shared\Domain\UnitOfWork;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Queries\NetworkScope;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Retries\Backoff;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\DatabaseServer;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema\SchemaVersions;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\WpdbUnitOfWork;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Events\ActionEventBus;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Events\InMemoryIntegrationEventBus;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Sites\WordPressNetworks;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Sites\WordPressSites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Time\HrtimeClock;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Time\SystemClock;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use wpdb;

/**
 * the objects of `Shared` over one connection,
 * each built once and shared by every module composed over them
 */
final readonly class Composition
{
    public Connection $connection;

    public CoreTables $coreTables;

    public SchemaVersions $schemaVersions;

    public DatabaseServer $databaseServer;

    /**
     * the lock of the network of the process,
     * which also gives those of the other networks and of each purpose
     */
    public Lock $networkLock;

    public InstallationLock $installationLock;

    public Sites $sites;

    public Networks $networks;

    /**
     * the rows of the shared tables the network of the process may touch
     */
    public NetworkScope $networkScope;

    public ClockInterface $clock;

    public EventBus $eventBus;

    /**
     * the events one module publishes for another,
     * in this process (`InMemoryIntegrationEventBus`)
     */
    public IntegrationEventBus $integrationEvents;

    public UnitOfWork $unitOfWork;

    /**
     * the user of the request, asked whether they operate the core
     */
    public CurrentUser $currentUser;

    private WordPressCurrentUser $wordPressCurrentUser;

    /**
     * @param LoggerInterface $logger the one log of the core,
     *                                told what the lock, the unit of work
     *                                and a loopback call cannot throw
     * @param string $coreVersion the version of this copy of the core,
     *                            which each module's schema holds
     *                            against the tables it finds
     * @param NetworkId $networkId the network wordpress loaded this process
     *                             for, which it serves until it ends
     * @param SiteId $siteId the site wordpress loaded this process for,
     *                       which it serves until it ends
     * @param Closure(): Limits $processLimits the limits of this process,
     *                                         as they stand at the call,
     *                                         which bound its waits
     *                                         for the database
     */
    public function __construct(
        wpdb $database,
        public LoggerInterface $logger,
        public string $coreVersion,
        NetworkId $networkId,
        SiteId $siteId,
        public Closure $processLimits,
        public MonotonicClock $monotonicClock = new HrtimeClock(),
    ) {
        $backoff              = new Backoff($monotonicClock, $processLimits);
        $this->connection     = new Connection($database, $backoff);
        $this->coreTables     = new CoreTables($database);
        $this->schemaVersions = new SchemaVersions($this->connection);
        $this->databaseServer = new DatabaseServer($this->connection);
        $this->sites          = new WordPressSites($siteId);
        $this->networks       = new WordPressNetworks(
            $networkId,
            $this->connection,
            $this->coreTables,
        );
        $lock                   = new AdvisoryLock($database, $logger);
        $this->networkLock      = $lock->forNetwork($networkId);
        $this->installationLock = new InstallationLock(
            $lock,
            $this->networks,
            $monotonicClock,
        );
        $this->networkScope = new NetworkScope(
            $this->connection,
            $this->coreTables,
            $this->networks,
            $this->sites,
        );
        $this->clock             = new SystemClock();
        $this->eventBus          = new ActionEventBus();
        $this->integrationEvents = new InMemoryIntegrationEventBus();
        $this->unitOfWork        = new WpdbUnitOfWork(
            $this->connection,
            $logger,
            $backoff,
        );
        $this->wordPressCurrentUser = new WordPressCurrentUser();
        $this->currentUser          = $this->wordPressCurrentUser;
    }

    /**
     * the capability wordpress grants the operator, by its name
     */
    public function operatorCapability(): string
    {
        return $this->wordPressCurrentUser->operatorCapability();
    }

    /**
     * removes what `Shared` keeps: the versions of the schemas,
     * once every module dropped its tables and forgot its version
     *
     * @throws DatabaseException
     */
    public function dropTables(): void
    {
        $this->schemaVersions->drop();
    }
}
