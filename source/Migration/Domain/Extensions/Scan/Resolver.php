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

use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * @internal turns a file into the migration it holds:
 *           its own value when that is a `Migration` or `Batched`,
 *           else what the first adapter that knows the format makes of it,
 *           the extension's own adapter before those of every extension,
 *           each in the order registered. a file nobody understands fails
 *           loudly, so it never stays pending unnoticed
 */
final readonly class Resolver
{
    public function __construct(
        private Registry $registry,
    ) {}

    /**
     * @throws InvalidMigrationFileException when no adapter knows the format
     *                                       of the file, the migration
     *                                       it holds is of both kinds,
     *                                       or is undone in both ways,
     *                                       or is batched
     *                                       in a repeatable file
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     */
    public function resolve(MigrationFile $file): Migration|Batched
    {
        $value = $file->value();

        if ($value instanceof Migration || $value instanceof Batched) {
            return self::unambiguous($value, $file);
        }

        $extensionAdapter = $this->registry->find($file->extensionId)?->adapter;
        $adapters         = $this->registry->adapters();

        if (null !== $extensionAdapter) {
            $adapters = [$extensionAdapter, ...$adapters];
        }

        foreach ($adapters as $adapter) {
            $adapted = $adapter->adapt($value, $file);

            if (null !== $adapted) {
                return self::unambiguous($adapted, $file);
            }
        }

        throw InvalidMigrationFileException::unknownFormat(
            $file->path,
            get_debug_type($value),
        );
    }

    /**
     * @throws InvalidMigrationFileException when the migration
     *                                       is of both kinds,
     *                                       is undone in both ways,
     *                                       or a repeatable file
     *                                       holds a batched one
     */
    private static function unambiguous(
        Migration|Batched $migration,
        MigrationFile $file,
    ): Migration|Batched {
        if ($migration instanceof Migration && $migration instanceof Batched) {
            throw InvalidMigrationFileException::ambiguous($file->path);
        }

        if (
            $migration instanceof Reversible
            && $migration instanceof BatchedReversible
        ) {
            throw InvalidMigrationFileException::ambiguouslyReversible(
                $file->path,
            );
        }

        // a cursor belongs to the contents it stepped through,
        // and a repeatable one is applied again whole once those change
        if (
            $migration instanceof Batched
            && MigrationCategory::Repeatable === $file->category
        ) {
            throw InvalidMigrationFileException::batchedRepeatable($file->path);
        }

        return $migration;
    }
}
