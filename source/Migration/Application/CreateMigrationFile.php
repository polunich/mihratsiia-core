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

namespace Polunich\Mihratsiia\Core\Migration\Application;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\CoreMigrationWriter;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\CreatedMigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\MigrationWriter;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\NameWords;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\NewMigration;
use Polunich\Mihratsiia\Core\Migration\Domain\Creation\NextName;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\FileNotCreatedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * creates the file of a new migration in a directory its extension registers,
 * in the format of the adapter of the extension where that writes one
 * (`MigrationWriter`), else in the core's own.
 * an adapter registered for every extension is not asked:
 * it reads the files of any extension
 * and tells nothing of the format this one writes.
 * the creation reads the names of the files and no ledger,
 * and runs no migration
 */
final readonly class CreateMigrationFile
{
    public function __construct(
        private Registry $registry,
        private Files $files,
        private ClockInterface $clock,
    ) {}

    /**
     * @param TargetKind|null $targetKind what the migration applies to,
     *                                    null for the one kind the extension
     *                                    registers a directory for
     * @param bool $isReversible whether the file has a `down()`
     *
     * @throws InvalidArgumentException when the name is too long,
     *                                  or a repeatable migration
     *                                  is to be reversible
     * @throws InvalidExtensionException when no extension of the id
     *                                   is registered, it registers
     *                                   no directory for the kind,
     *                                   or several where none is given,
     *                                   or a directory of it is there
     *                                   and cannot be read;
     *                                   when the code registers
     *                                   an extension wrongly
     * @throws InvalidMigrationFileException when a file of the extension
     *                                       is misnamed, the name is taken
     *                                       or declared removed, no name sorts
     *                                       after the last migration,
     *                                       or the file cannot be written
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     */
    public function __invoke(
        ExtensionId $extensionId,
        NameWords $words,
        ?TargetKind $targetKind,
        MigrationCategory $category,
        bool $isReversible,
    ): CreatedMigrationFile {
        $extension = $this->registry->extension($extensionId);
        $targetKind ??= self::onlyTargetKind($extension);
        $directory = $extension->directory($targetKind);

        if (null === $directory) {
            throw InvalidExtensionException::withoutDirectoryFor(
                $extensionId,
                $targetKind,
            );
        }

        $migration = new NewMigration(
            new MigrationId(
                $extensionId,
                $this->name($extension, $words, $category),
            ),
            $targetKind,
            isReversible: $isReversible,
        );
        $contents = self::writer($extension)->contents($migration);

        try {
            $isDirectoryCreated = $this->files->createDirectory($directory);
            $path               = $this->files->create(
                $directory,
                $migration->id->migrationName->value . MigrationFile::EXTENSION,
                $contents,
            );
        } catch (FileNotCreatedException $exception) {
            throw InvalidMigrationFileException::notCreated($exception);
        }

        return new CreatedMigrationFile(
            new MigrationFile(
                $extensionId,
                $targetKind,
                $path,
                $this->files,
            ),
            isDirectoryCreated: $isDirectoryCreated,
        );
    }

    /**
     * @throws InvalidExtensionException when the extension registers
     *                                   directories for several kinds
     */
    private static function onlyTargetKind(Extension $extension): TargetKind
    {
        $targetKinds = array_values(
            array_filter(
                TargetKind::cases(),
                static fn(TargetKind $targetKind): bool
                    => null !== $extension->directory($targetKind),
            ),
        );

        if (1 !== count($targetKinds)) {
            throw InvalidExtensionException::severalDirectories(
                $extension->id,
                $targetKinds,
            );
        }

        return $targetKinds[0];
    }

    /**
     * @throws InvalidArgumentException when the name is too long
     * @throws InvalidExtensionException when a directory of the extension
     *                                   cannot be read
     * @throws InvalidMigrationFileException
     */
    private function name(
        Extension $extension,
        NameWords $words,
        MigrationCategory $category,
    ): MigrationName {
        $files = $this->filesOf($extension);

        return match ($category) {
            MigrationCategory::Versioned => NextName::of(
                $words,
                $this->clock->now(),
                self::last($extension, $files),
            ),
            MigrationCategory::Repeatable => self::repeatableName(
                $extension,
                $words,
                $files,
            ),
        };
    }

    /**
     * the versioned migration whose name sorts last, those declared removed
     * among them: a new migration never takes the name of one
     *
     * @param list<MigrationFile> $files
     */
    private static function last(
        Extension $extension,
        array $files,
    ): ?MigrationId {
        $names = array_map(
            static fn(MigrationFile $file): string => $file->name->value,
            $files,
        );

        foreach (TargetKind::cases() as $targetKind) {
            array_push(
                $names,
                ...array_keys(
                    $extension->declarations->removed->versions($targetKind),
                ),
            );
        }

        $versioned = [];

        foreach ($names as $name) {
            $category = MigrationCategory::fromName(new MigrationName($name));

            if (MigrationCategory::Versioned === $category) {
                $versioned[] = $name;
            }
        }

        sort($versioned, SORT_STRING);

        $last = array_pop($versioned);

        return null === $last
            ? null
            : new MigrationId($extension->id, new MigrationName($last));
    }

    /**
     * @param list<MigrationFile> $files
     *
     * @throws InvalidArgumentException when the name is too long
     * @throws InvalidMigrationFileException when a migration of the extension
     *                                       has the name, on any kind
     *                                       of target, or had it once
     */
    private static function repeatableName(
        Extension $extension,
        NameWords $words,
        array $files,
    ): MigrationName {
        $name = new MigrationName(
            MigrationName::REPEATABLE_PREFIX . $words->value,
        );

        foreach ($files as $file) {
            if ($file->name->equals($name)) {
                throw InvalidMigrationFileException::exists($file->path);
            }
        }

        foreach (TargetKind::cases() as $targetKind) {
            $version = $extension->declarations->removed->version(
                $targetKind,
                $name,
            );

            if (null !== $version) {
                throw InvalidMigrationFileException::namedAsRemoved(
                    new MigrationId($extension->id, $name),
                    $version,
                );
            }
        }

        return $name;
    }

    /**
     * the migration files of the extension in all its directories.
     * one that is missing holds none: the first migration of an extension
     * is created before the directory of any is there
     *
     * @return list<MigrationFile>
     *
     * @throws InvalidExtensionException when a directory is there
     *                                   and cannot be read: the names in it
     *                                   are not known, so none is known
     *                                   to sort after every one of them
     * @throws InvalidMigrationFileException when a file is misnamed
     */
    private function filesOf(Extension $extension): array
    {
        $files = [];

        foreach (TargetKind::cases() as $targetKind) {
            $directory = $extension->directory($targetKind);

            if (null === $directory) {
                continue;
            }

            $paths = $this->files->inDirectoryIfThere($directory);

            if (null === $paths) {
                throw InvalidExtensionException::unreadableDirectory(
                    $extension->id,
                    $directory,
                );
            }

            foreach (
                array_filter($paths, MigrationFile::isAt(...)) as $path
            ) {
                $files[] = new MigrationFile(
                    $extension->id,
                    $targetKind,
                    $path,
                    $this->files,
                );
            }
        }

        return $files;
    }

    private static function writer(Extension $extension): MigrationWriter
    {
        return $extension->adapter instanceof MigrationWriter
            ? $extension->adapter
            : new CoreMigrationWriter();
    }
}
