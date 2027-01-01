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

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Domain\Batched;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Seed;

/**
 * one seed file of an extension, named by the file name without `.php`.
 * it is required when its seed is asked for,
 * so listing the files of an extension runs none of them
 *
 * @api
 */
final readonly class SeedFile
{
    public SeedName $name;

    /**
     * @throws InvalidSeedFileException when the file is misnamed
     *
     * @internal
     */
    public function __construct(
        public ExtensionId $extensionId,
        public TargetKind $targetKind,
        public string $path,
        private Files $files,
    ) {
        try {
            $this->name = new SeedName(
                basename($path, MigrationFile::EXTENSION),
            );
        } catch (InvalidArgumentException $exception) {
            throw InvalidSeedFileException::invalidName($path, $exception);
        }
    }

    public function id(): SeedId
    {
        return new SeedId($this->extensionId, $this->name);
    }

    /**
     * the seed the file returns when it is required;
     * whatever the file throws passes through
     *
     * @throws InvalidSeedFileException when the file returns no seed,
     *                                  or one that is both kinds
     *
     * @internal
     */
    public function seed(): Seed|Batched
    {
        $value = $this->files->value($this->path);

        if ($value instanceof Seed && $value instanceof Batched) {
            throw InvalidSeedFileException::ambiguous($this->path);
        }

        if ($value instanceof Seed || $value instanceof Batched) {
            return $value;
        }

        throw InvalidSeedFileException::unknownFormat(
            $this->path,
            get_debug_type($value),
        );
    }
}
