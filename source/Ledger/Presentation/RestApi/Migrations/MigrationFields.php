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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\RegisteredMigration;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\TargetFields;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * @internal the fields of the type `migrations`, each read off the status
 *           of a migration; a filter and a sort compare the value the core
 *           gives the field (`StatusEntryFields`)
 *
 * @phpstan-type Value string|int|bool|BackedEnum|DateTimeImmutable|null
 */
final class MigrationFields
{
    private function __construct() {}

    public static function id(RegisteredMigration $migration): string
    {
        return $migration->entry->id->key();
    }

    /**
     * @return Closure(RegisteredMigration): Value
     *
     * @throws LogicException when the type has no field of the name
     */
    public static function accessor(string $name): Closure
    {
        $accessors = self::accessors();

        if (! isset($accessors[$name])) {
            throw new LogicException(
                sprintf('the migrations have no field %s', $name),
            );
        }

        return $accessors[$name];
    }

    /**
     * how each field of the type is read, by its name
     *
     * @return array<string, Closure(RegisteredMigration): Value>
     */
    private static function accessors(): array
    {
        return [
            'id'          => self::id(...),
            'extensionId' => static fn(RegisteredMigration $migration): string
                => $migration->entry->id->migrationId->extensionId->value,
            'migrationName' => static fn(RegisteredMigration $migration): string
                => $migration->entry->id->migrationId->migrationName->value,
            'targetKind' => static fn(RegisteredMigration $migration): TargetKind
                => $migration->entry->id->target->kind(),
            'state' => static fn(RegisteredMigration $migration): State
                => $migration->entry->state(),
            'isOutstanding' => static fn(RegisteredMigration $migration): bool
                => $migration->entry->isOutstanding(),
            'isAutomatic' => static fn(RegisteredMigration $migration): bool
                => $migration->entry->isAutomatic,
            'checksum' => static fn(RegisteredMigration $migration): ?ChecksumState
                => ChecksumState::of($migration->entry),
            'startTime' => static fn(RegisteredMigration $migration): ?DateTimeImmutable
                => $migration->entry->startTime,
            'finishTime' => static fn(RegisteredMigration $migration): ?DateTimeImmutable
                => $migration->entry->finishTime,
            'durationMilliseconds' => static fn(RegisteredMigration $migration): ?int
                => $migration->entry->durationMilliseconds,
            'error' => static fn(RegisteredMigration $migration): ?string
                => self::worded($migration->entry->error),
            'validationError' => static fn(RegisteredMigration $migration): ?string
                => self::worded($migration->entry->validationError()),
        ];
    }

    /**
     * @return list<string> the label of each migration that was to wait
     *                      for this one and was applied before it
     */
    public static function earlyDependents(RegisteredMigration $migration): array
    {
        return array_map(
            static fn(MigrationId $dependent): string => $dependent->label(),
            $migration->entry->earlyDependents,
        );
    }

    /**
     * the site the migration applies to, which its relationship `site` links;
     * null for the installation and for the network
     */
    public static function siteId(RegisteredMigration $migration): ?string
    {
        return TargetFields::siteId($migration->entry->id->target);
    }

    /**
     * the site whose code registers the migration, which its relationship
     * `registeringSite` links
     */
    public static function registeringSiteId(
        RegisteredMigration $migration,
    ): string {
        return (string) $migration->registeringSiteId->value;
    }

    /**
     * the run that last wrote the row, which its relationship `run` links;
     * null for a baseline and where no row is kept
     */
    public static function runId(RegisteredMigration $migration): ?string
    {
        $runId = $migration->entry->runId;

        return null === $runId ? null : (string) $runId->value;
    }

    /**
     * a reason in the words of whoever reads the response, null for none
     */
    private static function worded(?Reason $reason): ?string
    {
        return null === $reason ? null : Wording::of($reason);
    }
}
