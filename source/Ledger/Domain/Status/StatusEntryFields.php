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

use Closure;
use DateTimeImmutable;
use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\FieldKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;

/**
 * the fields of the status of a migration a query names,
 * and the value each has in one
 *
 * @internal
 *
 * @phpstan-type Value int|string|bool|DateTimeImmutable|null
 */
final readonly class StatusEntryFields
{
    private function __construct() {}

    /**
     * the migration on its target as one text (`EntryId::key()`)
     */
    public static function id(): Field
    {
        return new Field('id', FieldKind::Text, []);
    }

    public static function extensionId(): Field
    {
        return new Field(
            'extensionId',
            FieldKind::Text,
            [
                Comparison::Equal,
                Comparison::In,
                Comparison::ContainsIgnoringCase,
            ],
        );
    }

    public static function migrationName(): Field
    {
        return new Field('migrationName', FieldKind::Text, [Comparison::Equal]);
    }

    public static function targetKind(): Field
    {
        return new Field(
            'targetKind',
            FieldKind::Choice,
            [Comparison::Equal],
            array_column(TargetKind::cases(), 'value'),
        );
    }

    public static function state(): Field
    {
        return new Field(
            'state',
            FieldKind::Choice,
            [Comparison::Equal, Comparison::In],
            array_column(State::cases(), 'value'),
        );
    }

    /**
     * whether a migrate run would apply the migration
     * (`StatusEntry::isOutstanding()`)
     */
    public static function isOutstanding(): Field
    {
        return new Field(
            'isOutstanding',
            FieldKind::Boolean,
            [Comparison::Equal],
        );
    }

    /**
     * whether a site applies the migration with no operator asking for it
     */
    public static function isAutomatic(): Field
    {
        return new Field(
            'isAutomatic',
            FieldKind::Boolean,
            [Comparison::Equal],
        );
    }

    /**
     * null as `ChecksumState::of()` gives none
     */
    public static function checksum(): Field
    {
        return new Field(
            'checksum',
            FieldKind::Choice,
            [Comparison::Equal, Comparison::IsNull],
            array_column(ChecksumState::cases(), 'value'),
        );
    }

    public static function startTime(): Field
    {
        return new Field('startTime', FieldKind::Moment, []);
    }

    public static function finishTime(): Field
    {
        return new Field('finishTime', FieldKind::Moment, []);
    }

    /**
     * the run that last wrote the row
     */
    public static function runId(): Field
    {
        return new Field('run.id', FieldKind::Number, []);
    }

    public static function all(): Fields
    {
        return new Fields(
            self::id(),
            self::extensionId(),
            self::migrationName(),
            self::targetKind(),
            self::state(),
            self::isOutstanding(),
            self::isAutomatic(),
            self::checksum(),
            self::startTime(),
            self::finishTime(),
            self::runId(),
        );
    }

    /**
     * @return int|string|bool|DateTimeImmutable|null null where the migration
     *                                                has none
     *
     * @throws LogicException when the status has no field of the name
     */
    public static function valueOf(
        StatusEntry $entry,
        Field $field,
    ): int|string|bool|DateTimeImmutable|null {
        $readings = self::readings();

        if (! isset($readings[$field->name])) {
            throw new LogicException(
                sprintf('the migrations have no field %s', $field->name),
            );
        }

        return $readings[$field->name]($entry);
    }

    /**
     * how the value of each field is read off the status of a migration,
     * by the name of the field
     *
     * @return array<string, Closure(StatusEntry): Value>
     */
    private static function readings(): array
    {
        return [
            self::id()->name
                => static fn(StatusEntry $entry): string
                    => $entry->id->key(),
            self::extensionId()->name
                => static fn(StatusEntry $entry): string
                    => $entry->id->migrationId->extensionId->value,
            self::migrationName()->name
                => static fn(StatusEntry $entry): string
                    => $entry->id->migrationId->migrationName->value,
            self::targetKind()->name
                => static fn(StatusEntry $entry): string
                    => $entry->id->target->kind()->value,
            self::state()->name
                => static fn(StatusEntry $entry): string
                    => $entry->state()->value,
            self::isOutstanding()->name
                => static fn(StatusEntry $entry): bool
                    => $entry->isOutstanding(),
            self::isAutomatic()->name
                => static fn(StatusEntry $entry): bool
                    => $entry->isAutomatic,
            self::checksum()->name
                => static fn(StatusEntry $entry): ?string
                    => ChecksumState::of($entry)?->value,
            self::startTime()->name
                => static fn(StatusEntry $entry): ?DateTimeImmutable
                    => $entry->startTime,
            self::finishTime()->name
                => static fn(StatusEntry $entry): ?DateTimeImmutable
                    => $entry->finishTime,
            self::runId()->name
                => static fn(StatusEntry $entry): ?int
                    => $entry->runId?->value,
        ];
    }
}
