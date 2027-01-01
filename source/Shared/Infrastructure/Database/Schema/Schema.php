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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Schema;

use Closure;
use LogicException;
use Polunich\Mihratsiia\Core\Shared\Domain\CoreVersion;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Table;

/**
 * the tables of one module at the version this code creates them.
 * the version is the module's row of `SchemaVersions`:
 * one for the installation, as the tables are, keyed by the module
 * in the namespace of its owner (`QualifiedName`), as `platform/job`.
 * a new installation gets each table as this version defines it;
 * one of an earlier version is brought up by the upgrade to each version
 * after its own, in order,
 * since `CREATE TABLE IF NOT EXISTS` leaves a table that exists as it is.
 * a version after the first without its upgrade is refused
 * as the schema is made, so a raised version cannot leave kept tables behind.
 * the row keeps beside the version the lowest version of the core
 * that may use the tables (`SchemaVersion`):
 * copies of the core of several versions share the tables,
 * as each site selects its own.
 * an upgrade that only adds leaves it, one that changes what older code reads
 * or writes raises it; a copy of the core below it refuses the tables,
 * to read them as to write them,
 * and a copy at or above it uses tables of a later version as they are.
 * only a major version of the core raises it: it stops the work of the core
 * on a site that runs an older copy, which nobody but the author
 * of the plugin or theme that bundles it can update.
 * the tables are brought up before the first write of a process.
 * a read finds nothing where they were never made,
 * so no read creates the tables;
 * tables kept at an earlier version are brought up before a read as well,
 * which would miss what a later version added.
 * they are brought up only on a database server the core supports
 * (`DatabaseServer`), so the core writes nothing on an older one.
 * a foreign key needs the table it references:
 * the schemas that hold such tables are brought up first,
 * and the tables of a schema are created in their order
 * and dropped in the reverse one
 */
final class Schema
{
    /**
     * the schemas brought up in this process, by `key()`.
     * static, so every object of a schema shares what the process knows,
     * and `drop()` forgets it
     *
     * @var array<string, true>
     */
    private static array $upSchemas = [];

    /**
     * the schemas whose tables this process found, by `key()`
     *
     * @var array<string, true>
     */
    private static array $heldSchemas = [];

    /**
     * `$upgrades` holds an upgrade for every version after the first,
     * by the version it brings the tables to. an upgrade takes the tables
     * from the version before it to its own: it alters what changed
     * and creates what was added, as they stood at its version.
     * it must be safe to run again, as a process may die inside it
     * before its version is kept
     *
     * @param Closure(): Limits $processLimits the limits of this process,
     *                                         whose time limit bounds the wait
     *                                         for another process bringing
     *                                         the same tables up
     * @param string $coreVersion the version of this copy
     *                            of the core (`CoreVersion`)
     * @param string $namespace the owner of the module (`QualifiedName`)
     * @param string $name the module, 1 or more characters of a-z and `_`,
     *                     up to `QualifiedName::LOCAL_NAME_MAXIMUM_LENGTH`;
     *                     in its namespace it keys the version
     *                     and names the lock
     * @param int $version the version this code creates
     *                     the tables at, 1 or more
     * @param string $compatibleCoreVersion the lowest version of the core
     *                                      that may use the tables
     *                                      at this version,
     *                                      no higher than this copy
     *                                      of the core (`CoreVersion`)
     * @param list<Table> $tables each after the tables
     *                            its foreign keys reference
     * @param array<int, Closure(Connection): void> $upgrades
     * @param list<Schema> $referencedSchemas the schemas of the other tables
     *                                        the foreign keys reference,
     *                                        whose modules drop theirs
     *                                        after this one
     *
     * @throws LogicException when the namespace or the name breaks its rule,
     *                        a version after the first has no upgrade,
     *                        an upgrade is to no version after the first
     *                        up to this one, either version of the core
     *                        breaks its rule, or the lowest version
     *                        of the core is above this copy of the core
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Lock $lock,
        private readonly Closure $processLimits,
        private readonly SchemaVersions $versions,
        private readonly DatabaseServer $server,
        private readonly string $coreVersion,
        private readonly string $namespace,
        private readonly string $name,
        private readonly int $version,
        private readonly string $compatibleCoreVersion,
        private readonly array $tables,
        private readonly array $upgrades = [],
        private readonly array $referencedSchemas = [],
    ) {
        QualifiedName::checkNamespace($namespace);

        if (
            strlen($name) > QualifiedName::LOCAL_NAME_MAXIMUM_LENGTH
            || 1 !== preg_match('/^[a-z_]+$/D', $name)
        ) {
            throw new LogicException(
                sprintf(
                    'a module is 1 to %d characters of a-z and "_", "%s" given',
                    QualifiedName::LOCAL_NAME_MAXIMUM_LENGTH,
                    $name,
                ),
            );
        }

        $expected = $version > 1 ? range(2, $version) : [];
        $given    = array_keys($upgrades);

        sort($given);

        if ($version < 1 || $given !== $expected) {
            throw new LogicException(sprintf(
                'the tables of the %s at version %d take an upgrade to each version from 2 to it, and no other; upgrades to [%s] given',
                $name,
                $version,
                implode(', ', $given),
            ));
        }

        CoreVersion::check($coreVersion);
        CoreVersion::check($compatibleCoreVersion);

        if (version_compare($compatibleCoreVersion, $coreVersion, '>')) {
            throw new LogicException(sprintf(
                'the tables of the %s cannot need version %s of the core or later, above this copy of the core, %s',
                $name,
                $compatibleCoreVersion,
                $coreVersion,
            ));
        }
    }

    /**
     * brings the tables up to this version, once per process
     *
     * @throws DatabaseException when the database server is older
     *                           than the core supports, the tables need
     *                           a later version of the core,
     *                           or they cannot be brought up
     * @throws LogicException when a transaction is open on the session:
     *                        the statements that define a table commit it,
     *                        so the tables are brought up before a unit
     *                        of work, by a read or a write that precedes it
     */
    public function ensure(): void
    {
        if (isset(self::$upSchemas[$this->key()])) {
            return;
        }

        if ($this->connection->isInTransaction()) {
            throw new LogicException(sprintf(
                'the tables of the %s are brought up inside a unit of work, which the statements that define a table would commit',
                $this->name,
            ));
        }

        $this->server->check();

        foreach ($this->referencedSchemas as $referenced) {
            $referenced->ensure();
        }

        try {
            $held = $this->lock
                ->forPurpose($this->namespace, $this->name . '_schema')
                ->take(self::lockWaitSeconds(($this->processLimits)()));
        } catch (LockHeldException $exception) {
            throw new DatabaseException(
                sprintf(
                    'the tables of the %s could not be brought up: another process holds their lock after %d s of waiting',
                    $this->name,
                    $exception->reason->number('waitSeconds'),
                ),
                0,
                $exception,
            );
        } catch (LockUnavailableException $exception) {
            throw new DatabaseException(
                sprintf(
                    'the tables of the %s could not be brought up: %s',
                    $this->name,
                    $exception->getMessage(),
                ),
                0,
                $exception,
            );
        }

        $held->run($this->bringUp(...));

        self::$upSchemas[$this->key()]   = true;
        self::$heldSchemas[$this->key()] = true;
    }

    /**
     * brings the tables up for a read and tells whether they are there to read:
     * tables kept at an earlier version are brought up to this one
     * (`ensure()`), since this code reads them as its own version defines them
     * and one of them added since would otherwise hide the rest;
     * no table is created where none is kept, so a read finds nothing.
     * the server is asked for the tables themselves rather
     * than the version read, which tells what the tables stand at, not
     * that they are there: a table dropped by hand leaves its version behind.
     * tables there are refused where they need a later version of the core,
     * as the reads and the writes that ask first would misread or break them.
     * a yes is kept for the process, as `ensure()` keeps its own:
     * a lowest version of the core another process raises
     * after it is seen by the next process
     *
     * @throws DatabaseException when the tables need a later version
     *                           of the core, or tables of an earlier
     *                           version cannot be brought up
     */
    public function bringUpForReading(): bool
    {
        if (isset(self::$heldSchemas[$this->key()])) {
            return true;
        }

        $kept = $this->versions->kept($this->qualifiedName());

        if (null !== $kept && $kept->version < $this->version) {
            $this->ensure();

            return true;
        }

        if (
            ! array_all(
                $this->tables,
                fn(Table $table): bool
                    => $this->connection->hasTable($table->name),
            )
        ) {
            return false;
        }

        $this->refuseALaterCore($kept);

        self::$heldSchemas[$this->key()] = true;

        return true;
    }

    /**
     * @throws DatabaseException when a table of another schema
     *                           still references one of these
     */
    public function drop(): void
    {
        foreach (array_reverse($this->tables) as $table) {
            $this->connection->write(
                $this->connection->prepare(
                    new Fragment('DROP TABLE IF EXISTS %i', [$table->name]),
                ),
            );
        }

        $this->versions->forget($this->qualifiedName());

        unset(self::$upSchemas[$this->key()], self::$heldSchemas[$this->key()]);
    }

    /**
     * tables of a later version, at a lowest version of the core this copy
     * meets, are used as they are: neither created at this version's
     * definition nor kept at this version. a raised lowest version
     * of the core is kept before the first upgrade, so a process that dies
     * inside one leaves older copies refusing the tables, and the version
     * is kept as each upgrade ends, so the next process goes on from the last.
     * the creation runs for tables at this version too,
     * so a table dropped by hand is made again
     *
     * @throws DatabaseException
     */
    private function bringUp(): void
    {
        $this->versions->create();

        $kept = $this->versions->kept($this->qualifiedName());

        $this->refuseALaterCore($kept);

        if (null !== $kept && $kept->version > $this->version) {
            return;
        }

        if (null !== $kept) {
            if (
                version_compare(
                    $this->compatibleCoreVersion,
                    $kept->compatibleCoreVersion,
                    '>',
                )
            ) {
                $compatibleCoreVersion = $this->compatibleCoreVersion;
            } else {
                $compatibleCoreVersion = $kept->compatibleCoreVersion;
            }

            if ($compatibleCoreVersion !== $kept->compatibleCoreVersion) {
                $this->versions->keep(
                    $this->qualifiedName(),
                    new SchemaVersion($kept->version, $compatibleCoreVersion),
                );
            }

            for ($next = $kept->version + 1; $next <= $this->version; ++$next) {
                ($this->upgrades[$next])($this->connection);

                $this->versions->keep(
                    $this->qualifiedName(),
                    new SchemaVersion($next, $compatibleCoreVersion),
                );
            }
        }

        foreach ($this->tables as $table) {
            $this->connection->create($table);
        }

        if (null === $kept) {
            $this->versions->keep(
                $this->qualifiedName(),
                new SchemaVersion($this->version, $this->compatibleCoreVersion),
            );
        }
    }

    /**
     * the wait for another process bringing the same tables up:
     * as long as its statements take, which no bound foretells,
     * so as long as this process has. that is its time limit,
     * a second begun counted whole, as the lock waits whole seconds,
     * and without one as long as it takes
     */
    private static function lockWaitSeconds(Limits $processLimits): int
    {
        $timeLimitSeconds = $processLimits->timeLimitSeconds;

        return null === $timeLimitSeconds
            ? PHP_INT_MAX
            : (int) ceil($timeLimitSeconds);
    }

    /**
     * @throws DatabaseException when the tables keep a lowest version
     *                           of the core above this copy
     */
    private function refuseALaterCore(?SchemaVersion $kept): void
    {
        if (
            null !== $kept
            && version_compare(
                $kept->compatibleCoreVersion,
                $this->coreVersion,
                '>',
            )
        ) {
            throw new DatabaseException(
                sprintf(
                    'the tables of the %s need version %s of the core or later, and this copy of the core is %s: a newer release changed them',
                    $this->name,
                    $kept->compatibleCoreVersion,
                    $this->coreVersion,
                ),
            );
        }
    }

    /**
     * the module in its namespace, which keys its version
     */
    private function qualifiedName(): string
    {
        return $this->namespace . '/' . $this->name;
    }

    /**
     * the full names of the tables, whose prefix tells the schemas
     * of two installs apart
     */
    private function key(): string
    {
        return implode(
            ' ',
            array_map(
                static fn(Table $table): string => $table->name,
                $this->tables,
            ),
        );
    }
}
