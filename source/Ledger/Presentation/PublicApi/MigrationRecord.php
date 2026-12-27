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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * where one migration stands on one target, read once, as the REST API
 * and `wp mihratsiia migration status` show it
 *
 * @api
 */
final readonly class MigrationRecord
{
    /**
     * @param ChecksumState|null $checksum whether an applied
     *                                     migration still matches its file;
     *                                     null while no row froze the checksum,
     *                                     and for a repeatable migration
     *                                     whose file changed,
     *                                     which `State::Outdated` tells
     * @param bool $isOutstanding whether a migrate run would apply it:
     *                            its file is on disk, and it is not applied,
     *                            as one marked deleted whose file is back,
     *                            or is repeatable and changed since
     * @param int|null $runId the run of the last attempt at the migration
     *                        on the target; null for a baseline
     *                        and where no row is kept
     * @param DateTimeImmutable|null $startTime when the last attempt began,
     *                                          or when a baseline recorded it;
     *                                          null where no row is kept
     * @param DateTimeImmutable|null $finishTime when it was applied,
     *                                           paused or failed last,
     *                                           or when a baseline recorded it;
     *                                           null while an attempt runs
     *                                           and where no row is kept
     * @param int|null $durationMilliseconds how long the last attempt ran,
     *                                       0 while it runs
     *                                       and for a baseline;
     *                                       null where no row is kept
     * @param Reason|null $error why the last attempt failed;
     *                           null where it did not fail
     * @param Reason|null $validationError why a migrate run refuses
     *                                     the extension over the migration:
     *                                     its file is gone, cannot be read,
     *                                     or changed after a versioned
     *                                     migration was applied;
     *                                     null where it does not
     * @param int $registeringSiteId the site whose code registers
     *                               the extension as it is told here:
     *                               the site of the process in its own status,
     *                               and in that of the network
     *                               (`Migrator::networkStatus()`) the lowest
     *                               that registers it and does not refuse it,
     *                               one no process of which answered last
     */
    public function __construct(
        public MigrationId $migrationId,
        public Target $target,
        public State $state,
        public ?ChecksumState $checksum,
        public bool $isOutstanding,
        public ?int $runId,
        public ?DateTimeImmutable $startTime,
        public ?DateTimeImmutable $finishTime,
        public ?int $durationMilliseconds,
        public ?Reason $error,
        public ?Reason $validationError,
        public int $registeringSiteId,
    ) {}

    /**
     * @internal
     */
    public static function fromMigration(RegisteredMigration $migration): self
    {
        $entry = $migration->entry;

        return new self(
            $entry->id->migrationId,
            $entry->id->target,
            $entry->state(),
            ChecksumState::of($entry),
            isOutstanding: $entry->isOutstanding(),
            runId: $entry->runId?->value,
            startTime: $entry->startTime,
            finishTime: $entry->finishTime,
            durationMilliseconds: $entry->durationMilliseconds,
            error: $entry->error,
            validationError: $entry->validationError(),
            registeringSiteId: $migration->registeringSiteId->value,
        );
    }
}
