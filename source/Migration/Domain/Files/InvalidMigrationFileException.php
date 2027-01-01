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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Files;

use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use RuntimeException;
use Throwable;

/**
 * a migration file that cannot take part in a migrate run: misnamed,
 * named twice, unreadable, or returning what this runner refuses to apply;
 * or one that cannot be created: its name is taken or declared removed,
 * no name sorts after the last one, or its path cannot be written.
 * it tells why in no language as well (`Explained`)
 *
 * @api
 */
final class InvalidMigrationFileException extends RuntimeException implements
    Explained
{
    /**
     * a file whose name breaks the rule of `MigrationName`: `path`
     */
    public const string INVALID_NAME = Area::NAMESPACE_NAME
        . '/migration file misnamed';

    /**
     * a name in two directories of the extension:
     * `extension`, `migration`
     */
    public const string NAMED_TWICE = Area::NAMESPACE_NAME
        . '/migration file named twice';

    /**
     * a file that cannot be read: `path`
     */
    public const string UNREADABLE = Area::NAMESPACE_NAME
        . '/migration file unreadable';

    /**
     * a file that returns what neither this runner
     * nor an adapter knows: `path`, `type`
     */
    public const string UNKNOWN_FORMAT = Area::NAMESPACE_NAME
        . '/migration file of unknown format';

    /**
     * a repeatable file that returns a batched migration: `path`
     */
    public const string BATCHED_REPEATABLE = Area::NAMESPACE_NAME
        . '/migration file batched and repeatable';

    /**
     * a file whose migration is both a `Migration` and `Batched`: `path`
     */
    public const string AMBIGUOUS = Area::NAMESPACE_NAME
        . '/migration file ambiguous';

    /**
     * a file whose migration is both `Reversible`
     * and `BatchedReversible`: `path`
     */
    public const string AMBIGUOUSLY_REVERSIBLE = Area::NAMESPACE_NAME
        . '/migration file ambiguously reversible';

    /**
     * a file to be created whose name one of the extension has,
     * or whose path is taken: `path`, that of the one there
     */
    public const string EXISTS = Area::NAMESPACE_NAME
        . '/migration file exists';

    /**
     * a file to be created by the name of a migration
     * its extension declares removed: `extension`, `migration`, `version`
     */
    public const string NAMED_AS_REMOVED = Area::NAMESPACE_NAME
        . '/migration file named as removed';

    /**
     * a file to be created after a migration that no name sorts after,
     * as one whose date is none of the calendar: `extension`, `migration`
     */
    public const string NO_LATER_NAME = Area::NAMESPACE_NAME
        . '/migration file without later name';

    /**
     * a file to be created, or the directory for it,
     * that cannot be written: `path`
     */
    public const string UNWRITABLE = Area::NAMESPACE_NAME
        . '/migration file unwritable';

    /**
     * @internal
     */
    private function __construct(
        public readonly Reason $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct($reason->summary(), previous: $previous);
    }

    /**
     * @internal
     */
    public static function invalidName(
        string $path,
        ?Throwable $previous = null,
    ): self {
        return new self(
            new Reason(self::INVALID_NAME, ['path' => $path]),
            $previous,
        );
    }

    /**
     * @internal
     */
    public static function namedTwice(MigrationId $id): self
    {
        return new self(new Reason(
            self::NAMED_TWICE,
            [
                'extension' => $id->extensionId->value,
                'migration' => $id->migrationName->value,
            ],
        ));
    }

    /**
     * @internal
     */
    public static function unreadable(string $path): self
    {
        return new self(new Reason(self::UNREADABLE, ['path' => $path]));
    }

    /**
     * @internal
     */
    public static function unknownFormat(string $path, string $type): self
    {
        return new self(new Reason(
            self::UNKNOWN_FORMAT,
            ['path' => $path, 'type' => $type],
        ));
    }

    /**
     * @internal
     */
    public static function batchedRepeatable(string $path): self
    {
        return new self(new Reason(
            self::BATCHED_REPEATABLE,
            ['path' => $path],
        ));
    }

    /**
     * @internal
     */
    public static function ambiguous(string $path): self
    {
        return new self(new Reason(self::AMBIGUOUS, ['path' => $path]));
    }

    /**
     * @internal
     */
    public static function ambiguouslyReversible(string $path): self
    {
        return new self(
            new Reason(self::AMBIGUOUSLY_REVERSIBLE, ['path' => $path]),
        );
    }

    /**
     * @internal
     */
    public static function exists(string $path): self
    {
        return new self(new Reason(self::EXISTS, ['path' => $path]));
    }

    /**
     * @internal
     */
    public static function namedAsRemoved(
        MigrationId $id,
        string $version,
    ): self {
        return new self(new Reason(
            self::NAMED_AS_REMOVED,
            [
                'extension' => $id->extensionId->value,
                'migration' => $id->migrationName->value,
                'version'   => $version,
            ],
        ));
    }

    /**
     * @internal
     */
    public static function noLaterName(MigrationId $last): self
    {
        return new self(new Reason(
            self::NO_LATER_NAME,
            [
                'extension' => $last->extensionId->value,
                'migration' => $last->migrationName->value,
            ],
        ));
    }

    /**
     * @internal
     */
    public static function notCreated(FileNotCreatedException $exception): self
    {
        $code = $exception->isPathTaken ? self::EXISTS : self::UNWRITABLE;

        return new self(
            new Reason($code, ['path' => $exception->path]),
            $exception,
        );
    }
}
