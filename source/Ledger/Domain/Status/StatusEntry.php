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
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * where one migration stands on one target, from its file and its ledger row:
 * the one place that tells whether a migrate run applies it (outstanding),
 * applies it again (outdated) or refuses its extension over it (invalid)
 *
 * @internal
 */
final readonly class StatusEntry
{
    /**
     * an applied migration whose file is gone,
     * which a repair marks deleted: `migration`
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
     */
    public static function of(
        EntryId $id,
        ?MigrationFile $file,
        ?Entry $row,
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
     * the state the row records, unless the file says more:
     * gone, or changed under a repeatable migration applied here;
     * pending where there is no row.
     * a row recorded deleted stays deleted whatever the file says:
     * `repair` recorded it, and a file back on disk makes it outstanding
     */
    public function state(): State
    {
        return match (true) {
            State::Deleted === $this->recordedState => State::Deleted,
            ! $this->isOnDisk                       => State::Missing,
            $this->isOutdated()                     => State::Outdated,
            default                                 => $this->recordedState
                ?? State::Pending,
        };
    }

    /**
     * a migrate run would apply it once nothing refuses its extension:
     * pending (no row), failed, running (a migrate run that died),
     * rolling back (a rollback that died), paused,
     * deleted and back on disk, or outdated
     */
    public function isOutstanding(): bool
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
     * or changed under a versioned migration
     */
    public function isInvalid(): bool
    {
        return false === $this->checksumMatches
            && (
                ! $this->isOnDisk
                    || null !== $this->fileFailure
                    || MigrationCategory::Versioned === $this->category()
            );
    }

    /**
     * why a migrate run refuses its extension over the migration,
     * null where it does not: the file gone (`MISSING`), the file that cannot
     * be read (its own reason), or a versioned file changed (`ALTERED`)
     */
    public function validationError(): ?Reason
    {
        $migration = [
            'migration' => $this->id->migrationId->migrationName->value,
        ];

        return match (true) {
            ! $this->isInvalid() => null,
            ! $this->isOnDisk    => new Reason(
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
}
