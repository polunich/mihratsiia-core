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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status;

use DateTimeImmutable;
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * where one migration stands on one target, from its file, its ledger row
 * and its condition: the one place that tells whether a migrate run applies it
 * (outstanding), applies it again (outdated), passes over it (skipped)
 * or refuses its extension over it (invalid)
 *
 * @internal
 */
final readonly class StatusEntry
{
    /**
     * an applied migration whose file is gone and that its extension
     * does not declare removed, which a repair marks deleted: `migration`
     */
    public const string MISSING = Area::NAMESPACE_NAME
        . '/applied migration missing';

    /**
     * an applied versioned migration whose file changed,
     * which a repair accepts: `migration`
     */
    public const string ALTERED = Area::NAMESPACE_NAME
        . '/applied migration altered';

    /**
     * @param State|null $recordedState what the row records,
     *                                  null where there is no row
     * @param bool|null $checksumMatches null while no row froze the checksum;
     *                                   false once the file changed,
     *                                   is gone or cannot be read
     * @param Checksum|null $fileChecksum the file's, where a row froze one
     *                                    to compare it
     *                                    with and the file was read
     * @param Reason|null $fileFailure why the file cannot be read,
     *                                 null where it was read or there is none
     * @param bool $hasUnmetCondition whether the condition of the migration
     *                                (`Conditional`) does not hold
     *                                on the target
     * @param string|null $removalVersion the version of the code that removed
     *                                    the migration, as its extension
     *                                    declares it (`RemovedMigrations`),
     *                                    null where it declares none
     * @param list<MigrationId> $earlyDependents the migrations of other
     *                                           extensions asked to wait
     *                                           for this one
     *                                           (`Extension::withDependents()`)
     *                                           that were applied before it
     * @param bool $isAutomatic whether a site applies the migration
     *                          with no operator asking for it:
     *                          its extension switched that on
     *                          (`Extension::withAutomaticMigration()`)
     *                          and does not declare it manual
     *
     * @throws InvalidArgumentException when no row holds
     *                                  the state (`State::isRecorded()`)
     */
    public function __construct(
        public EntryId $id,
        public ?State $recordedState,
        public bool $isOnDisk,
        public ?bool $checksumMatches,
        public ?RunId $runId = null,
        public ?DateTimeImmutable $startTime = null,
        public ?DateTimeImmutable $finishTime = null,
        public ?int $durationMilliseconds = null,
        public ?Reason $error = null,
        public ?Checksum $fileChecksum = null,
        public ?Reason $fileFailure = null,
        public bool $hasUnmetCondition = false,
        public ?string $removalVersion = null,
        public array $earlyDependents = [],
        public bool $isAutomatic = false,
    ) {
        if (null !== $recordedState && ! $recordedState->isRecorded()) {
            throw new InvalidArgumentException(
                sprintf(
                    'a row of the ledger records no state %s',
                    $recordedState->value,
                ),
            );
        }
    }

    /**
     * the status of the migration from its file and its row on the target,
     * either missing: the checksum of the file is read once,
     * where a row froze one
     *
     * @param string|null $removalVersion as the constructor takes it
     */
    public static function of(
        EntryId $id,
        ?MigrationFile $file,
        ?Entry $row,
        ?string $removalVersion = null,
    ): self {
        $checksumMatches = null;
        $fileChecksum    = null;
        $fileFailure     = null;

        if (null !== $row && $row->state->freezesChecksum()) {
            try {
                $fileChecksum    = $file?->checksum();
                $checksumMatches = true === $fileChecksum?->equals(
                    $row->checksum,
                );
            } catch (InvalidMigrationFileException $exception) {
                $checksumMatches = false;
                $fileFailure     = $exception->reason;
            }
        }

        return new self(
            $id,
            $row?->state,
            isOnDisk: null !== $file,
            checksumMatches: $checksumMatches,
            runId: $row?->runId,
            startTime: $row?->startTime,
            finishTime: $row?->finishTime,
            durationMilliseconds: $row?->durationMilliseconds,
            error: $row?->error,
            fileChecksum: $fileChecksum,
            fileFailure: $fileFailure,
            removalVersion: $removalVersion,
        );
    }

    /**
     * this status, of a migration whose condition does not hold on the target
     */
    public function skipped(): self
    {
        return $this->with(
            hasUnmetCondition: true,
            earlyDependents: $this->earlyDependents,
            isAutomatic: $this->isAutomatic,
        );
    }

    /**
     * this status, of a migration that others were applied before,
     * though they were asked to wait for it
     *
     * @param list<MigrationId> $earlyDependents
     */
    public function withEarlyDependents(array $earlyDependents): self
    {
        return $this->with(
            hasUnmetCondition: $this->hasUnmetCondition,
            earlyDependents: $earlyDependents,
            isAutomatic: $this->isAutomatic,
        );
    }

    /**
     * this status, with whether a site applies the migration
     * with no operator asking for it
     */
    public function withAutomatic(bool $isAutomatic): self
    {
        return $this->with(
            hasUnmetCondition: $this->hasUnmetCondition,
            earlyDependents: $this->earlyDependents,
            isAutomatic: $isAutomatic,
        );
    }

    /**
     * whether the migration is versioned or repeatable, which its name tells
     */
    public function category(): MigrationCategory
    {
        return MigrationCategory::fromName(
            $this->id->migrationId->migrationName,
        );
    }

    /**
     * the state the row records, unless the file or the condition says more:
     * the file gone, or changed under a repeatable migration applied here,
     * or a migration a run would reach skipped; pending where there is no row.
     * an applied one that its extension declares removed is deleted
     * before a run marks it so.
     * a row recorded deleted or replaced stays so whatever the file says,
     * and a file back on disk makes it outstanding.
     * one rolled back is not missing without its file: nothing of it is left.
     * one left rolling back stays so whatever the condition says:
     * its `down()` may have run in part, and the next rollback ends it
     */
    public function state(): State
    {
        return match (true) {
            State::Deleted === $this->recordedState,
            $this->isRemoved()                       => State::Deleted,
            State::Replaced === $this->recordedState => State::Replaced,
            $this->isMissing()                       => State::Missing,
            State::RollingBack === $this->recordedState
                => State::RollingBack,
            $this->isConsidered() && $this->hasUnmetCondition
                                => State::Skipped,
            $this->isOutdated() => State::Outdated,
            default             => $this->recordedState ?? State::Pending,
        };
    }

    /**
     * a migrate run would apply it once nothing refuses its extension:
     * the run considers it, and its condition holds
     */
    public function isOutstanding(): bool
    {
        return $this->isConsidered() && ! $this->hasUnmetCondition;
    }

    /**
     * a migrate run considers it once nothing refuses its extension,
     * to apply it or, its condition not holding, to skip it:
     * pending (no row), failed, running (a migrate run that died),
     * rolling back (a rollback that did not end), rolled back, paused,
     * deleted or replaced and back on disk, or outdated
     */
    public function isConsidered(): bool
    {
        return $this->isOnDisk
            && (
                null === $this->recordedState
                    || ! $this->recordedState->isApplied()
                    || $this->isOutdated()
            );
    }

    /**
     * `State::Outdated`, where the file could be read
     */
    public function isOutdated(): bool
    {
        return MigrationCategory::Repeatable === $this->category()
            && $this->isOnDisk
            && null === $this->fileFailure
            && true === $this->recordedState?->isApplied()
            && false === $this->checksumMatches;
    }

    /**
     * a migrate run refuses its extension over it: the row froze a checksum,
     * and the file is gone, cannot be read,
     * or changed under a versioned migration.
     * one applied whole that its extension declares removed is not invalid
     */
    public function isInvalid(): bool
    {
        return false === $this->checksumMatches
            && ! $this->isRemoved()
            && (
                ! $this->isOnDisk
                    || null !== $this->fileFailure
                    || MigrationCategory::Versioned === $this->category()
            );
    }

    /**
     * why a migrate run refuses its extension over the migration,
     * null where it does not: the file gone (`MISSING`), or removed
     * by the extension before the migration was applied whole
     * (`UnappliedRemovals::NOT_APPLIED`), the file that cannot
     * be read (its own reason), or a versioned file changed (`ALTERED`)
     */
    public function validationError(): ?Reason
    {
        $name      = $this->id->migrationId->migrationName->value;
        $migration = ['migration' => $name];

        return match (true) {
            ! $this->isInvalid()           => null,
            null !== $this->removalVersion => UnappliedRemovals::reason(
                $name,
                $this->removalVersion,
            ),
            ! $this->isOnDisk => new Reason(
                self::MISSING,
                $migration,
            ),
            null !== $this->fileFailure => $this->fileFailure,
            default                     => new Reason(
                self::ALTERED,
                $migration,
            ),
        };
    }

    /**
     * whether the file is gone of a migration that left something here,
     * or that may have
     */
    private function isMissing(): bool
    {
        return ! $this->isOnDisk && State::RolledBack !== $this->recordedState;
    }

    /**
     * whether the migration is applied here
     * and its extension declares it removed
     */
    private function isRemoved(): bool
    {
        return null !== $this->removalVersion
            && true === $this->recordedState?->isApplied();
    }

    /**
     * @param list<MigrationId> $earlyDependents
     */
    private function with(
        bool $hasUnmetCondition,
        array $earlyDependents,
        bool $isAutomatic,
    ): self {
        return new self(
            $this->id,
            $this->recordedState,
            isOnDisk: $this->isOnDisk,
            checksumMatches: $this->checksumMatches,
            runId: $this->runId,
            startTime: $this->startTime,
            finishTime: $this->finishTime,
            durationMilliseconds: $this->durationMilliseconds,
            error: $this->error,
            fileChecksum: $this->fileChecksum,
            fileFailure: $this->fileFailure,
            hasUnmetCondition: $hasUnmetCondition,
            removalVersion: $this->removalVersion,
            earlyDependents: $earlyDependents,
            isAutomatic: $isAutomatic,
        );
    }
}
