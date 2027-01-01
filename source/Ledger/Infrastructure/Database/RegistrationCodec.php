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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Database;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\PendingBaseline;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Activation;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\Declarations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\LinkedMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\ManualMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\RemovedMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\SeedDirectories;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Column;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Moment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\JsonColumn;
use ValueError;

/**
 * a registration as the column of its table keeps it, JSON of ASCII
 * (`JsonColumn`). a location and a directory are paths of any bytes,
 * and the name of a manual migration is any text the code gives:
 * each goes in as base64. the extensions the registration runs after,
 * and those its migrations need, are lists of pairs:
 * PHP would make a list of a map whose ids happen to count from zero.
 * a member of what the extension declares of its migrations is left out
 * where it declares nothing, and a row without the member reads so.
 * what a baseline threw is kept as long as the error of a run,
 * what a `text` column holds
 */
final class RegistrationCodec
{
    private const string COLUMN = 'registration';

    private function __construct() {}

    public static function encoded(Registration $registration): string
    {
        $fields = [
            'ownerKind'   => $registration->ownerKind->value,
            'owner'       => self::encodedPath($registration->owner?->location),
            'path'        => self::encodedPath($registration->path),
            'activation'  => $registration->activation->value,
            'directories' => array_map(
                base64_encode(...),
                $registration->directories,
            ),
            'after'    => self::afterFields($registration->after),
            'baseline' => self::baselineFields($registration->baseline),
        ];
        $removed = self::removedFields($registration->declarations->removed);

        if ([] !== $removed) {
            $fields['removedMigrations'] = $removed;
        }

        $fields += array_filter([
            'dependencies' => $registration->declarations
                ->dependencies
                ->labels(),
            'dependents'       => $registration->declarations->dependents->labels(),
            'manualMigrations' => array_map(
                base64_encode(...),
                $registration->declarations->manual->names,
            ),
            'isAutomatic'      => $registration->declarations->isAutomatic,
            'neededExtensions' => self::neededFields(
                $registration->neededExtensions,
            ),
        ]);

        return JsonColumn::encoded($fields);
    }

    /**
     * @throws DatabaseException when the text is no JSON,
     *                           or JSON of no registration
     */
    public static function decoded(
        ExtensionId $extensionId,
        string $json,
    ): Registration {
        $fields = JsonColumn::decoded($json);

        try {
            return self::registration($extensionId, self::map($fields));
        } catch (
            InvalidArgumentException|ValueError $exception
        ) {
            throw JsonColumn::unreadable(self::COLUMN, $exception);
        }
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @throws InvalidArgumentException when a field holds no value of its kind
     * @throws ValueError when an enum has no case of a value
     * @throws DatabaseException when a time holds no moment
     */
    private static function registration(
        ExtensionId $extensionId,
        array $fields,
    ): Registration {
        $kind        = OwnerKind::from(self::text($fields, 'ownerKind'));
        $activation  = Activation::from(self::text($fields, 'activation'));
        $directories = self::directories(self::map($fields['directories'] ?? null));
        $after       = self::after(self::items($fields['after'] ?? null));
        $baseline    = self::baseline($fields['baseline'] ?? null);
        $location    = self::path($fields, 'owner');
        $needed      = self::neededExtensions(
            self::items($fields['neededExtensions'] ?? []),
        );
        $declarations = new Declarations(
            self::removedMigrations(
                self::map($fields['removedMigrations'] ?? []),
            ),
            self::linkedMigrations($fields, 'dependencies'),
            self::linkedMigrations($fields, 'dependents'),
            self::manualMigrations(
                self::items($fields['manualMigrations'] ?? []),
            ),
            // not recorded: a site runs seeds by the code it loads itself
            SeedDirectories::none(),
            isAutomatic: self::isAutomatic($fields),
        );

        if (null !== $location) {
            return Registration::ofOwner(
                $extensionId,
                new Owner($kind, $location),
                $activation,
                $directories,
                $after,
                $baseline,
                $declarations,
                $needed,
            );
        }

        $path = self::path($fields, 'path');

        if (null === $path) {
            throw self::invalid('path');
        }

        return Registration::ofUninstalledCode(
            $extensionId,
            $kind,
            $path,
            $activation,
            $directories,
            $after,
            $baseline,
            $declarations,
            $needed,
        );
    }

    private static function encodedPath(?string $path): ?string
    {
        return null === $path ? null : base64_encode($path);
    }

    /**
     * @param array<array-key, string|null> $after by extension id
     *
     * @return list<array{extension: string, digest: string|null}>
     */
    private static function afterFields(array $after): array
    {
        $fields = [];

        foreach ($after as $id => $digest) {
            // PHP keeps an id of digits alone as an integer key
            $fields[] = ['extension' => (string) $id, 'digest' => $digest];
        }

        return $fields;
    }

    /**
     * @return array<
     *     value-of<TargetKind>,
     *     array<string, string>,
     * > by the kind of target, then by migration name,
     *   the kinds that have one alone
     */
    private static function removedFields(RemovedMigrations $removed): array
    {
        $fields = [];

        foreach (TargetKind::cases() as $kind) {
            $versions = $removed->versions($kind);

            if ([] !== $versions) {
                $fields[$kind->value] = $versions;
            }
        }

        return $fields;
    }

    /**
     * @param array<array-key, mixed> $fields as `removedFields()` gives them
     *
     * @throws InvalidArgumentException when a name or a version
     *                                  breaks its rule
     */
    private static function removedMigrations(array $fields): RemovedMigrations
    {
        $removed = RemovedMigrations::none();

        foreach (TargetKind::cases() as $kind) {
            foreach (self::versions($fields, $kind) as $name => $version) {
                $removed = $removed->with(
                    $kind,
                    new MigrationName((string) $name),
                    $version,
                );
            }
        }

        return $removed;
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<string, string> by migration name
     *
     * @throws InvalidArgumentException
     */
    private static function versions(array $fields, TargetKind $kind): array
    {
        $ofKind   = self::map($fields[$kind->value] ?? []);
        $versions = [];

        foreach (array_keys($ofKind) as $name) {
            $versions[(string) $name] = self::text($ofKind, (string) $name);
        }

        return $versions;
    }

    /**
     * @param array<array-key, mixed> $fields those of the registration
     *
     * @throws InvalidArgumentException when a name or a label breaks its rule
     */
    private static function linkedMigrations(
        array $fields,
        string $name,
    ): LinkedMigrations {
        $linked = LinkedMigrations::none();

        foreach (self::map($fields[$name] ?? []) as $ofExtension => $labels) {
            foreach (self::items($labels) as $label) {
                if (! is_string($label)) {
                    throw self::invalid($name);
                }

                $linked = $linked->with(
                    new MigrationName((string) $ofExtension),
                    MigrationId::ofLabel($label),
                );
            }
        }

        return $linked;
    }

    /**
     * @param list<mixed> $names each as base64
     *
     * @throws InvalidArgumentException when one is no base64
     */
    private static function manualMigrations(array $names): ManualMigrations
    {
        $decoded = [];

        foreach (array_keys($names) as $position) {
            $name = self::path($names, $position);

            if (null === $name) {
                throw self::invalid('manualMigrations');
            }

            $decoded[] = $name;
        }

        return ManualMigrations::of($decoded);
    }

    /**
     * @param array<array-key, mixed> $fields those of the registration
     *
     * @throws InvalidArgumentException when the field holds no yes or no
     */
    private static function isAutomatic(array $fields): bool
    {
        $isAutomatic = $fields['isAutomatic'] ?? false;

        if (! is_bool($isAutomatic)) {
            throw self::invalid('isAutomatic');
        }

        return $isAutomatic;
    }

    /**
     * @param array<array-key, bool> $neededExtensions by extension id
     *
     * @return list<array{extension: string, isRegistered: bool}>
     */
    private static function neededFields(array $neededExtensions): array
    {
        $fields = [];

        foreach ($neededExtensions as $id => $isRegistered) {
            // PHP keeps an id of digits alone as an integer key
            $fields[] = [
                'extension'    => (string) $id,
                'isRegistered' => $isRegistered,
            ];
        }

        return $fields;
    }

    /**
     * @param list<mixed> $items as `neededFields()` gives them
     *
     * @return array<array-key, bool> by extension id
     *
     * @throws InvalidArgumentException
     */
    private static function neededExtensions(array $items): array
    {
        $needed = [];

        foreach ($items as $item) {
            $pair         = self::map($item);
            $isRegistered = $pair['isRegistered'] ?? null;

            if (! is_bool($isRegistered)) {
                throw self::invalid('neededExtensions');
            }

            $id = new ExtensionId(self::text($pair, 'extension'));

            $needed[$id->value] = $isRegistered;
        }

        return $needed;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function baselineFields(?PendingBaseline $baseline): ?array
    {
        if (null === $baseline) {
            return null;
        }

        if (null !== $baseline->failure) {
            return [
                'failure' => JsonColumn::longestStart(
                    $baseline->failure,
                    Column::TEXT_CAPACITY_BYTES,
                ),
            ];
        }

        return [
            'entries' => array_map(self::entryFields(...), $baseline->entries),
        ];
    }

    /**
     * @return array{
     *     migration: string,
     *     targetKind: string,
     *     targetId: int,
     *     checksum: string|null,
     *     applicationTime: string|null,
     * } the target by its kind and its id (`Target::of()`)
     */
    private static function entryFields(BaselineEntry $entry): array
    {
        return [
            'migration'       => $entry->migrationName->value,
            'targetKind'      => $entry->target->kind()->value,
            'targetId'        => $entry->target->id(),
            'checksum'        => $entry->checksum?->value,
            'applicationTime' => null === $entry->applicationTime
                ? null
                : Moment::toColumn($entry->applicationTime),
        ];
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<value-of<TargetKind>, string>
     *
     * @throws InvalidArgumentException
     * @throws ValueError when a directory is of no kind of target
     */
    private static function directories(array $fields): array
    {
        $directories = [];

        foreach (array_keys($fields) as $kind) {
            $targetKind = TargetKind::from((string) $kind);
            $path       = self::path($fields, $kind);

            if (null === $path) {
                throw self::invalid('directories');
            }

            $directories[$targetKind->value] = $path;
        }

        return $directories;
    }

    /**
     * @param list<mixed> $items
     *
     * @return array<array-key, string|null> by extension id
     *
     * @throws InvalidArgumentException
     */
    private static function after(array $items): array
    {
        $after = [];

        foreach ($items as $item) {
            $pair   = self::map($item);
            $digest = $pair['digest'] ?? null;

            if (null !== $digest && ! is_string($digest)) {
                throw self::invalid('after');
            }

            $id                = new ExtensionId(self::text($pair, 'extension'));
            $after[$id->value] = $digest;
        }

        return $after;
    }

    /**
     * @throws InvalidArgumentException
     * @throws DatabaseException when a time holds no moment
     */
    private static function baseline(mixed $fields): ?PendingBaseline
    {
        if (null === $fields) {
            return null;
        }

        $fields = self::map($fields);

        if (isset($fields['failure'])) {
            return PendingBaseline::unreadable(self::text($fields, 'failure'));
        }

        return PendingBaseline::declaring(
            array_map(
                self::entry(...),
                self::items($fields['entries'] ?? null),
            ),
        );
    }

    /**
     * @throws InvalidArgumentException when the entry holds no name
     *                                  or no target, or a name, a target
     *                                  or a checksum that breaks its rule
     * @throws ValueError when the target is of no kind
     * @throws DatabaseException when the time holds no moment
     */
    private static function entry(mixed $fields): BaselineEntry
    {
        $fields   = self::map($fields);
        $targetId = $fields['targetId'] ?? null;
        $checksum = $fields['checksum'] ?? null;
        $time     = $fields['applicationTime'] ?? null;

        if (
            ! is_int($targetId)
            || (null !== $checksum && ! is_string($checksum))
            || (null !== $time && ! is_string($time))
        ) {
            throw self::invalid('baseline');
        }

        return new BaselineEntry(
            self::text($fields, 'migration'),
            Target::of(
                TargetKind::from(self::text($fields, 'targetKind')),
                $targetId,
            ),
            $checksum,
            null === $time ? null : Moment::fromColumn($time),
        );
    }

    /**
     * the path a field holds as base64, null where it holds none
     *
     * @param array<array-key, mixed> $fields
     *
     * @throws InvalidArgumentException when the field holds no base64
     */
    private static function path(array $fields, int|string $name): ?string
    {
        $encoded = $fields[$name] ?? null;

        if (null === $encoded) {
            return null;
        }

        $path = is_string($encoded) ? base64_decode($encoded, true) : false;

        if (false === $path) {
            throw self::invalid((string) $name);
        }

        return $path;
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @throws InvalidArgumentException when the field holds no text
     */
    private static function text(array $fields, string $name): string
    {
        $text = $fields[$name] ?? null;

        if (! is_string($text)) {
            throw self::invalid($name);
        }

        return $text;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException when the value is no object of JSON
     */
    private static function map(mixed $value): array
    {
        if (! is_array($value)) {
            throw self::invalid('an object');
        }

        return $value;
    }

    /**
     * @return list<mixed>
     *
     * @throws InvalidArgumentException when the value is no list of JSON
     */
    private static function items(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::invalid('a list');
        }

        return $value;
    }

    private static function invalid(string $field): InvalidArgumentException
    {
        return new InvalidArgumentException(
            sprintf('a registration holds no %s', $field),
        );
    }
}
