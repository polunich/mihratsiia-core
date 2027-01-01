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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Files;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * one migration file of an extension, named by the file name without `.php`.
 * its contents are read when they are asked for, each time,
 * so listing the files of an extension reads none of them
 *
 * @api
 */
final readonly class MigrationFile
{
    public const string EXTENSION = '.php';

    public MigrationName $name;

    public MigrationCategory $category;

    /**
     * @throws InvalidMigrationFileException when the file is misnamed
     */
    public function __construct(
        public ExtensionId $extensionId,
        public TargetKind $targetKind,
        public string $path,
        private Files $files,
    ) {
        try {
            $this->name = new MigrationName(basename($path, self::EXTENSION));
        } catch (InvalidArgumentException $exception) {
            throw InvalidMigrationFileException::invalidName($path, $exception);
        }

        $this->category = MigrationCategory::fromName($this->name);
    }

    /**
     * whether the entry of a registered directory is a file
     * the extension ships: every `.php` file is one, a hidden one aside
     *
     * @internal
     */
    public static function isAt(string $path): bool
    {
        $name = basename($path);

        return str_ends_with($name, self::EXTENSION)
            && ! str_starts_with($name, '.');
    }

    /**
     * the migration among those of every extension:
     * the extension of the file with its name
     */
    public function id(): MigrationId
    {
        return new MigrationId($this->extensionId, $this->name);
    }

    /**
     * the checksum of the contents the file holds now
     *
     * @throws InvalidMigrationFileException when the file cannot be read
     */
    public function checksum(): Checksum
    {
        $contents = $this->files->contents($this->path);

        if (null === $contents) {
            throw InvalidMigrationFileException::unreadable($this->path);
        }

        return Checksum::of($contents);
    }

    /**
     * what the file returns when it is required
     *
     * @internal
     */
    public function value(): mixed
    {
        return $this->files->value($this->path);
    }
}
