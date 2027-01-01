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

namespace Polunich\Mihratsiia\Core\Seed\Domain\Files;

use Polunich\Mihratsiia\Core\Migration\Domain\Files\FileNotCreatedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Domain\Area;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedId;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\UnseededReason;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use RuntimeException;
use Throwable;

/**
 * a seed file that cannot take part in a run: misnamed, named twice,
 * in a directory that cannot be read, or returning no seed;
 * or one that cannot be created: its extension registers no directory for it,
 * its name is taken, or its path cannot be written.
 * it tells why in no language as well (`Explained`)
 *
 * @api
 */
final class InvalidSeedFileException extends RuntimeException implements
    Explained
{
    /**
     * a file whose name breaks the rule of `SeedName`: `path`
     */
    public const string INVALID_NAME = Area::NAMESPACE_NAME
        . '/seed file misnamed';

    /**
     * a name in two directories of the extension: `extension`, `seed`
     */
    public const string NAMED_TWICE = Area::NAMESPACE_NAME
        . '/seed file named twice';

    /**
     * a directory of seeds that does not exist or cannot be read:
     * `extension`, `directory`
     */
    public const string UNREADABLE_DIRECTORY = Area::NAMESPACE_NAME
        . '/seed directory unreadable';

    /**
     * a file that returns no seed: `path`, `type`
     */
    public const string UNKNOWN_FORMAT = Area::NAMESPACE_NAME
        . '/seed file of unknown format';

    /**
     * a file whose seed is both a `Seed` and `Batched`: `path`
     */
    public const string AMBIGUOUS = Area::NAMESPACE_NAME
        . '/seed file ambiguous';

    /**
     * a file to be created for a kind of target its extension registers
     * no directory of seeds for: `extension`, `targetKind`
     */
    public const string NO_DIRECTORY_FOR_TARGET_KIND = Area::NAMESPACE_NAME
        . '/extension without seed directory for target kind';

    /**
     * a file to be created for no kind of target in particular,
     * where its extension registers directories of seeds for several:
     * `extension`, `targetKinds`, joined by commas
     */
    public const string SEVERAL_DIRECTORIES = Area::NAMESPACE_NAME
        . '/extension with several seed directories';

    /**
     * a file to be created whose name a seed of the extension has,
     * or whose path is taken: `path`, that of the one there
     */
    public const string EXISTS = Area::NAMESPACE_NAME . '/seed file exists';

    /**
     * a file to be created, or the directory for it,
     * that cannot be written: `path`
     */
    public const string UNWRITABLE = Area::NAMESPACE_NAME
        . '/seed file unwritable';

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
    public static function namedTwice(SeedId $id): self
    {
        return new self(new Reason(
            self::NAMED_TWICE,
            [
                'extension' => $id->extensionId->value,
                'seed'      => $id->seedName->value,
            ],
        ));
    }

    /**
     * @internal
     */
    public static function unreadableDirectory(
        ExtensionId $id,
        string $directory,
    ): self {
        return new self(new Reason(
            self::UNREADABLE_DIRECTORY,
            ['extension' => $id->value, 'directory' => $directory],
        ));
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
    public static function ambiguous(string $path): self
    {
        return new self(new Reason(self::AMBIGUOUS, ['path' => $path]));
    }

    /**
     * @internal
     */
    public static function withoutSeeds(ExtensionId $id): self
    {
        return new self(UnseededReason::noSeeds($id));
    }

    /**
     * @internal
     */
    public static function withoutDirectoryFor(
        ExtensionId $id,
        TargetKind $targetKind,
    ): self {
        return new self(new Reason(
            self::NO_DIRECTORY_FOR_TARGET_KIND,
            ['extension' => $id->value, 'targetKind' => $targetKind->value],
        ));
    }

    /**
     * @internal
     *
     * @param list<TargetKind> $targetKinds
     */
    public static function severalDirectories(
        ExtensionId $id,
        array $targetKinds,
    ): self {
        return new self(new Reason(
            self::SEVERAL_DIRECTORIES,
            [
                'extension'   => $id->value,
                'targetKinds' => implode(
                    ', ',
                    array_column($targetKinds, 'value'),
                ),
            ],
        ));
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
    public static function notCreated(FileNotCreatedException $exception): self
    {
        $code = $exception->isPathTaken ? self::EXISTS : self::UNWRITABLE;

        return new self(
            new Reason($code, ['path' => $exception->path]),
            $exception,
        );
    }
}
