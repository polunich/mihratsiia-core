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

use RuntimeException;

/**
 * a file, or the directory for one, that was not created:
 * something is at its path already, or the path cannot be written
 *
 * @internal
 */
final class FileNotCreatedException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly string $path,
        public readonly bool $isPathTaken,
    ) {
        parent::__construct($message);
    }

    public static function pathTaken(string $path): self
    {
        return new self(
            sprintf('%s was not created: something is there already', $path),
            $path,
            isPathTaken: true,
        );
    }

    public static function unwritable(string $path): self
    {
        return new self(
            sprintf('%s was not created: it cannot be written', $path),
            $path,
            isPathTaken: false,
        );
    }
}
