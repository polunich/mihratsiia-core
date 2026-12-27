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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

/**
 * where one migration stands on one target. a row of the ledger records
 * some of the states; `Pending`, `Outdated` and `Missing` are read
 * from the file beside the row or its absence. a minor version may add a case,
 * so code outside that matches on one keeps a `default` arm
 *
 * @api
 */
enum State: string
{
    /**
     * no row: the migration was never applied here
     */
    case Pending = 'pending';
    /**
     * applying now; found under the lock, it is a migrate run that died,
     * and the migration is outstanding
     */
    case Running = 'running';
    /**
     * a `Batched` migration stopped by the time limit;
     * the next migrate run resumes at its cursor
     */
    case Paused  = 'paused';
    case Applied = 'applied';

    /**
     * undoing now: a rollback marks the row
     * before `down()` runs and removes it after.
     * found under the lock, it is a rollback that died,
     * `down()` may have run in part, and the migration is outstanding:
     * the next rollback of its run runs `down()` again,
     * and the next migrate run applies it again
     */
    case RollingBack = 'rolling back';
    /**
     * the last attempt threw; the message is kept and the next migrate
     * run tries again
     */
    case Failed = 'failed';
    /**
     * applied once, its file gone since, and `repair` told so; kept as history.
     * a file of that name appearing again is a new migration
     */
    case Deleted = 'deleted';
    /**
     * recorded as applied without running, for a database that already
     * had the change
     */
    case Baseline = 'baseline';
    /**
     * a repeatable migration applied here whose file changed since,
     * which a migrate run applies again
     */
    case Outdated = 'outdated';
    /**
     * a row whose file is gone, which `repair` has not marked deleted
     */
    case Missing = 'missing';

    /**
     * whether a row of the ledger holds the state
     *
     * @internal
     */
    public function isRecorded(): bool
    {
        return ! in_array(
            $this,
            [self::Pending, self::Outdated, self::Missing],
            true,
        );
    }

    /**
     * whether a row in the state says the migration is applied
     */
    public function isApplied(): bool
    {
        return self::Applied === $this || self::Baseline === $this;
    }

    /**
     * whether a row in the state fixes the file's checksum:
     * an applied migration, or a batched one that has started,
     * must not change under the rows that recorded it
     *
     * @internal
     */
    public function freezesChecksum(): bool
    {
        return $this->isApplied() || self::Paused === $this;
    }

    /**
     * @internal
     *
     * @return list<self>
     */
    public static function freezing(): array
    {
        return array_values(
            array_filter(
                self::cases(),
                static fn(self $state): bool => $state->freezesChecksum(),
            ),
        );
    }
}
