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
 * from the file beside the row or its absence, and `Skipped`
 * from the condition of the migration. a minor version may add a case,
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
     * undoing now: a rollback marks the row so before `down()` runs,
     * and `RolledBack` after, or `Failed` where it threw.
     * found under the lock, it is a rollback that died,
     * or one its time limit stopped between the steps of a `BatchedReversible`
     * migration. the migration may be undone in part and is outstanding:
     * the next rollback of its run runs `down()` again,
     * or goes on at the cursor of the steps,
     * and the next migrate run applies it again from its start
     */
    case RollingBack = 'rolling back';
    /**
     * undone whole by a rollback, so nothing of it is left here:
     * the next migrate run applies it, whatever its file holds then.
     * its file gone, there is nothing to apply and nothing to repair
     */
    case RolledBack = 'rolled back';
    /**
     * the last attempt threw; the message is kept, and the next migrate run
     * applies the migration. where the attempt was a rollback,
     * the next rollback of the same run may undo it instead, as `RollingBack`
     * tells: `down()` runs again, or its steps go on at their cursor
     */
    case Failed = 'failed';
    /**
     * applied once, its file gone since: marked so by `repair`,
     * or declared removed by the extension
     * (`Extension::withRemovedMigrations()`); kept as history.
     * a file of that name appearing again is a new migration
     */
    case Deleted = 'deleted';
    /**
     * never applied here: its extension had removed it before it came
     * to the target, where what the extension ships stands in for it
     */
    case Replaced = 'replaced';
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
     * a `Conditional` migration a migrate run would reach, whose condition
     * does not hold here: the run passes over it, so it is not outstanding,
     * and each run asks the condition again
     */
    case Skipped = 'skipped';
    /**
     * a row whose file is gone with nothing to account for it:
     * `repair` did not mark it deleted, the extension does not declare it
     * removed, and no rollback undid it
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
            [self::Pending, self::Outdated, self::Skipped, self::Missing],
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
     * whether something of a migration whose row is in the state is left
     * on the target that builds on the migrations it needs.
     * a baseline was applied by no run, of which its row could tell.
     * one marked deleted is history: no code runs over it any more
     *
     * @internal
     *
     * @param bool $hasRemains whether the row tells that a run left something:
     *                         it applied the migration
     *                         (`Entry::$applyingRunId`), or stopped
     *                         between its steps, which leaves a cursor
     */
    public function reliesOnOthers(bool $hasRemains): bool
    {
        return match ($this) {
            self::Baseline => true,
            self::Deleted  => false,
            default        => $hasRemains,
        };
    }

    /**
     * the states in which a row relies on others,
     * where it tells that a run left something, or does not
     *
     * @internal
     *
     * @return list<self>
     */
    public static function relying(bool $hasRemains): array
    {
        $relying = [];

        foreach (self::cases() as $state) {
            if ($state->reliesOnOthers(hasRemains: $hasRemains)) {
                $relying[] = $state;
            }
        }

        return $relying;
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
