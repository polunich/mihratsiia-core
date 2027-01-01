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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Files;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;

/**
 * the seed files of one extension, as they are on disk.
 * a misnamed file refuses the seeds of the extension
 * instead of being skipped silently,
 * and so does a registered directory that cannot be read:
 * a mistyped path would otherwise look like an extension without seeds
 *
 * @internal
 */
final readonly class AvailableSeeds
{
    /**
     * @param array<value-of<TargetKind>, list<SeedFile>> $files
     */
    private function __construct(
        public Extension $extension,
        private array $files,
    ) {}

    /**
     * @throws InvalidSeedFileException when a directory of seeds
     *                                  cannot be read, a file is misnamed
     *                                  or a name is in two directories
     */
    public static function of(Extension $extension, Files $files): self
    {
        $byTargetKind = [];
        $names        = [];

        foreach (TargetKind::cases() as $targetKind) {
            $ofKind = self::ofKind($extension, $targetKind, $files);

            foreach ($ofKind as $file) {
                if (isset($names[$file->name->value])) {
                    throw InvalidSeedFileException::namedTwice($file->id());
                }

                $names[$file->name->value] = true;
            }

            $byTargetKind[$targetKind->value] = $ofKind;
        }

        return new self($extension, $byTargetKind);
    }

    /**
     * the one seed of the name, null where the extension has none of it
     */
    public function only(SeedName $name): ?self
    {
        foreach ($this->files as $targetKind => $files) {
            foreach ($files as $file) {
                if ($file->name->equals($name)) {
                    return new self($this->extension, [$targetKind => [$file]]);
                }
            }
        }

        return null;
    }

    /**
     * @return list<SeedFile> in name order
     */
    public function files(TargetKind $targetKind): array
    {
        return $this->files[$targetKind->value] ?? [];
    }

    /**
     * @return list<SeedFile> in the order of the names, not of the paths:
     *                        `-` sorts before the `.` of `.php`,
     *                        which would put `posts-more` before `posts`
     *
     * @throws InvalidSeedFileException when the directory cannot be read
     *                                  or a file is misnamed
     */
    private static function ofKind(
        Extension $extension,
        TargetKind $targetKind,
        Files $files,
    ): array {
        $directory = $extension->seedDirectory($targetKind);

        if (null === $directory) {
            return [];
        }

        $paths = $files->inDirectory($directory);

        if (null === $paths) {
            throw InvalidSeedFileException::unreadableDirectory(
                $extension->id,
                $directory,
            );
        }

        $seeds = [];

        foreach (array_filter($paths, MigrationFile::isAt(...)) as $path) {
            $seeds[] = new SeedFile(
                $extension->id,
                $targetKind,
                $path,
                $files,
            );
        }

        usort(
            $seeds,
            static fn(SeedFile $left, SeedFile $right): int
                => strcmp($left->name->value, $right->name->value),
        );

        return $seeds;
    }
}
