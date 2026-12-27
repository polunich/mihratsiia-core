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
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * the migration files of one extension as they are on disk now. every `.php`
 * file of a registered directory is a migration, a hidden one aside,
 * so a misnamed file refuses the extension instead of being skipped silently;
 * a registered directory that cannot be read refuses it too, since a mistyped
 * path would otherwise look like an extension without migrations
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
     *                                   cannot be read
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
                array_filter($inDirectory, self::isMigration(...)),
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

    public function file(MigrationName $name): ?MigrationFile
    {
        return $this->byName[$name->value] ?? null;
    }

    private static function isMigration(string $path): bool
    {
        $name = basename($path);

        return str_ends_with($name, MigrationFile::EXTENSION)
            && ! str_starts_with($name, '.');
    }
}
