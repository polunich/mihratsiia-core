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

namespace Polunich\Mihratsiia\Core\Seed\Application;

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\FileNotCreatedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\CreatedSeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedTemplate;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * creates the file of a new seed in a directory its extension registers.
 * it runs no seed
 *
 * @internal
 */
final readonly class CreateSeedFile
{
    public function __construct(
        private Registry $registry,
        private Files $files,
    ) {}

    /**
     * @param TargetKind|null $targetKind what the seed fills, null for the one
     *                                    kind the extension registers
     *                                    a directory of seeds for
     *
     * @throws InvalidExtensionException when no extension of the id
     *                                   is registered; when the code registers
     *                                   an extension wrongly
     * @throws InvalidSeedFileException when the extension registers
     *                                  no directory of seeds for the kind,
     *                                  or several where none is given,
     *                                  or one that is there
     *                                  and cannot be read; when a seed of it
     *                                  has the name, or the file
     *                                  cannot be written
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     */
    public function __invoke(
        ExtensionId $extensionId,
        SeedName $name,
        ?TargetKind $targetKind,
    ): CreatedSeedFile {
        $extension = $this->registry->extension($extensionId);
        $targetKind ??= self::onlyTargetKind($extension);
        $directory = $extension->seedDirectory($targetKind);

        if (null === $directory) {
            throw InvalidSeedFileException::withoutDirectoryFor(
                $extensionId,
                $targetKind,
            );
        }

        $this->requireNameFree($extension, $name);

        try {
            $isDirectoryCreated = $this->files->createDirectory($directory);
            $path               = $this->files->create(
                $directory,
                $name->value . MigrationFile::EXTENSION,
                SeedTemplate::contents(),
            );
        } catch (FileNotCreatedException $exception) {
            throw InvalidSeedFileException::notCreated($exception);
        }

        return new CreatedSeedFile(
            new SeedFile($extensionId, $targetKind, $path, $this->files),
            isDirectoryCreated: $isDirectoryCreated,
        );
    }

    /**
     * @throws InvalidSeedFileException when the extension registers
     *                                  no directory of seeds,
     *                                  or one for each of several kinds
     */
    private static function onlyTargetKind(Extension $extension): TargetKind
    {
        $targetKinds = $extension->declarations->seeds->targetKinds();

        if ([] === $targetKinds) {
            throw InvalidSeedFileException::withoutSeeds($extension->id);
        }

        if (1 !== count($targetKinds)) {
            throw InvalidSeedFileException::severalDirectories(
                $extension->id,
                $targetKinds,
            );
        }

        return $targetKinds[0];
    }

    /**
     * the name is one of the extension, whichever directory it is in.
     * a directory that is missing holds none:
     * the first seed is created before it is there
     *
     * @throws InvalidSeedFileException when a seed has the name,
     *                                  or a directory is there
     *                                  and cannot be read,
     *                                  so its names are not known
     */
    private function requireNameFree(
        Extension $extension,
        SeedName $name,
    ): void {
        $fileName = $name->value . MigrationFile::EXTENSION;

        foreach (
            $extension->declarations->seeds->targetKinds() as $targetKind
        ) {
            $directory = (string) $extension->seedDirectory($targetKind);
            $paths     = $this->files->inDirectoryIfThere($directory);

            if (null === $paths) {
                throw InvalidSeedFileException::unreadableDirectory(
                    $extension->id,
                    $directory,
                );
            }

            $taken = array_find(
                $paths,
                static fn(string $path): bool => $fileName === basename($path),
            );

            if (null !== $taken) {
                throw InvalidSeedFileException::exists($taken);
            }
        }
    }
}
