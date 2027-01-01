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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * the migration files of one extension, as they are on disk.
 * a misnamed file refuses the extension instead of being skipped silently,
 * and so does a registered directory that cannot be read:
 * a mistyped path would otherwise look like an extension without migrations.
 * so does a declaration that the files contradict:
 * a migration declared removed that has a file,
 * one declared manual or with a dependency that has none,
 * and a dependency on one of the extension that runs later
 */
final readonly class AvailableMigrations
{
    /**
     * @param array<value-of<TargetKind>, list<MigrationFile>> $files
     * @param array<string, MigrationFile> $byName
     */
    private function __construct(
        public Extension $extension,
        private array $files,
        private array $byName,
    ) {}

    /**
     * @throws InvalidExtensionException when a registered directory
     *                                   cannot be read, a migration
     *                                   declared removed has a file,
     *                                   one declared manual has none,
     *                                   or a dependency is declared
     *                                   of one without a file
     *                                   or on a later one of the extension
     * @throws InvalidMigrationFileException when a file is misnamed
     *                                       or a name is in two directories
     */
    public static function of(Extension $extension, Files $files): self
    {
        $byTargetKind = [];
        $byName       = [];

        foreach (TargetKind::cases() as $targetKind) {
            $byTargetKind[$targetKind->value] = [];
            $directory                        = $extension->directory(
                $targetKind,
            );

            if (null === $directory) {
                continue;
            }

            $inDirectory = $files->inDirectory($directory);

            if (null === $inDirectory) {
                throw InvalidExtensionException::unreadableDirectory(
                    $extension->id,
                    $directory,
                );
            }

            $paths = array_values(
                array_filter($inDirectory, MigrationFile::isAt(...)),
            );

            sort($paths, SORT_STRING);

            foreach ($paths as $path) {
                $file = new MigrationFile(
                    $extension->id,
                    $targetKind,
                    $path,
                    $files,
                );

                if (isset($byName[$file->name->value])) {
                    throw InvalidMigrationFileException::namedTwice(
                        $file->id(),
                    );
                }

                $byTargetKind[$targetKind->value][] = $file;
                $byName[$file->name->value]         = $file;
            }
        }

        self::checkRemoved($extension, $byName);
        self::checkManual($extension, $byName);
        self::checkDependencies($extension, $byName);

        return new self($extension, $byTargetKind, $byName);
    }

    /**
     * @return list<MigrationFile> in name order, which puts the repeatable
     *                             ones after the versioned ones:
     *                             `R` sorts after every digit
     */
    public function files(TargetKind $targetKind): array
    {
        return $this->files[$targetKind->value] ?? [];
    }

    /**
     * whether a migration for the kind of target is on disk or declared removed
     */
    public function declares(TargetKind $targetKind): bool
    {
        return [] !== $this->files($targetKind)
            || $this->extension->declarations->removed->has($targetKind);
    }

    public function file(MigrationName $name): ?MigrationFile
    {
        return $this->byName[$name->value] ?? null;
    }

    /**
     * @param array<string, MigrationFile> $byName
     *
     * @throws InvalidExtensionException when a migration declared removed,
     *                                   of any kind of target, has a file
     */
    private static function checkRemoved(
        Extension $extension,
        array $byName,
    ): void {
        foreach (TargetKind::cases() as $targetKind) {
            $versions = array_intersect_key(
                $extension->declarations->removed->versions($targetKind),
                $byName,
            );
            $name = array_key_first($versions);

            if (null !== $name) {
                throw InvalidExtensionException::removedMigrationOnDisk(
                    $byName[$name]->id(),
                    $versions[$name],
                );
            }
        }
    }

    /**
     * @param array<string, MigrationFile> $byName
     *
     * @throws InvalidExtensionException when a migration declared manual
     *                                   has no file
     */
    private static function checkManual(
        Extension $extension,
        array $byName,
    ): void {
        foreach ($extension->declarations->manual->names as $name) {
            if (! isset($byName[$name])) {
                throw InvalidExtensionException::manualMigrationWithoutFile(
                    $extension->id,
                    $name,
                );
            }
        }
    }

    /**
     * @param array<string, MigrationFile> $byName
     *
     * @throws InvalidExtensionException when a migration of the extension
     *                                   that the declarations name has no file,
     *                                   or one needs another that runs later
     */
    private static function checkDependencies(
        Extension $extension,
        array $byName,
    ): void {
        $dependencies = $extension->declarations->dependencies;
        $dependents   = $extension->declarations->dependents;

        foreach ($dependencies->pairs($extension->id) as [$waiting, $needed]) {
            $dependent = self::declared($extension, $waiting, $byName);

            if ($needed->extensionId->equals($extension->id)) {
                self::checkOrder($extension, $needed, $dependent, $byName);
            }
        }

        foreach ($dependents->pairs($extension->id) as [$needed, $waiting]) {
            self::declared($extension, $needed, $byName);

            if ($waiting->extensionId->equals($extension->id)) {
                $dependent = self::declared($extension, $waiting, $byName);

                self::checkOrder($extension, $needed, $dependent, $byName);
            }
        }
    }

    /**
     * @param array<string, MigrationFile> $byName
     *
     * @throws InvalidExtensionException when the migration has no file
     */
    private static function declared(
        Extension $extension,
        MigrationId $migrationId,
        array $byName,
    ): MigrationFile {
        $name = $migrationId->migrationName->value;

        if (! isset($byName[$name])) {
            throw InvalidExtensionException::dependencyOfUnknownMigration(
                $extension->id,
                $name,
            );
        }

        return $byName[$name];
    }

    /**
     * one that the extension declares removed has no file (`checkRemoved()`)
     * and is met by what stands in for it,
     * so no order of the names is asked of it
     *
     * @param array<string, MigrationFile> $byName
     *
     * @throws InvalidExtensionException when the needed one has no file
     *                                   and is not declared removed,
     *                                   or a migrate run takes it
     *                                   after the dependent one
     */
    private static function checkOrder(
        Extension $extension,
        MigrationId $needed,
        MigrationFile $dependent,
        array $byName,
    ): void {
        if ($extension->declarations->removed->names($needed->migrationName)) {
            return;
        }

        $file = self::declared($extension, $needed, $byName);

        if (self::position($file) >= self::position($dependent)) {
            throw InvalidExtensionException::dependencyOnLaterMigration(
                $dependent->id(),
                $needed->migrationName,
            );
        }
    }

    /**
     * where a migrate run takes the file among those of its extension
     *
     * @return array{int, string}
     */
    private static function position(MigrationFile $file): array
    {
        return [$file->targetKind->depth(), $file->name->value];
    }
}
