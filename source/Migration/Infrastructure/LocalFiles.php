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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure;

use FilesystemIterator;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\FileNotCreatedException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use SplFileInfo;
use Throwable;
use UnexpectedValueException;

/**
 * the files of the local filesystem. one instance serves the process,
 * so the outcome of a file that declares named symbols
 * is remembered for as long as the process runs (`value()`)
 */
final class LocalFiles implements Files
{
    /**
     * what each file that declared a named symbol returned
     * or threw when it was required, by its real path,
     * so a file reached through a link is the same file
     *
     * @var array<string, array{value: mixed}|array{thrown: Throwable}>
     */
    private array $outcomes = [];

    public function __construct(
        private readonly Opcache $opcache,
    ) {}

    /**
     * a directory is read entry by entry rather than matched by `glob()`,
     * which would read `[`, `*` and `?` in its path as a pattern
     * and answer a directory it cannot open as an empty one.
     * a separator the directory ends in, as a root does, is not doubled
     */
    #[Override]
    public function inDirectory(string $directory): ?array
    {
        // the iterator refuses an empty path with a `ValueError`;
        // it names no directory
        if ('' === $directory) {
            return null;
        }

        try {
            $entries = new FilesystemIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS,
            );
        } catch (UnexpectedValueException) {
            return null;
        }

        $paths = [];

        foreach ($entries as $entry) {
            if ($entry instanceof SplFileInfo && ! $entry->isDir()) {
                $paths[] = self::path($directory, $entry->getFilename());
            }
        }

        return $paths;
    }

    /**
     * PHP answers alike for a path it may not reach and one where nothing is,
     * so a directory below one this process may not search is not found
     */
    #[Override]
    public function inDirectoryIfThere(string $directory): ?array
    {
        return $this->inDirectory($directory)
            ?? (is_dir($directory) ? null : []);
    }

    #[Override]
    public function entriesOfDirectory(string $directory): ?array
    {
        // an empty path, which `scandir()` refuses with a `ValueError`,
        // names no directory
        $names = '' === $directory
            ? false
            : @scandir($directory, SCANDIR_SORT_NONE);

        if (false === $names) {
            return null;
        }

        $paths = [];

        foreach ($names as $name) {
            if ('.' !== $name && '..' !== $name) {
                $paths[] = self::path($directory, $name);
            }
        }

        return $paths;
    }

    #[Override]
    public function contents(string $path): ?string
    {
        // a directory opens as a file of no bytes
        if (! is_file($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        return false === $contents ? null : $contents;
    }

    /**
     * makes the directory first and looks at what is there only where PHP
     * refused: between a look and the making another process may make it
     */
    #[Override]
    public function createDirectory(string $directory): bool
    {
        // WP_Filesystem may ask for the credentials of a server
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
        if (@mkdir($directory, recursive: true)) {
            return true;
        }

        if (is_dir($directory)) {
            return false;
        }

        throw FileNotCreatedException::unwritable($directory);
    }

    /**
     * the mode `x` makes the file or fails where one is at the path,
     * in one operation; but it follows a link to a missing file
     * and makes that file, so a link is refused first
     */
    #[Override]
    public function create(
        string $directory,
        string $fileName,
        string $contents,
    ): string {
        $path = self::path($directory, $fileName);

        if (is_link($path)) {
            throw FileNotCreatedException::pathTaken($path);
        }

        // WP_Filesystem writes over a file that is there
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        // phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink
        $file = @fopen($path, 'x');

        if (false === $file) {
            throw file_exists($path)
                ? FileNotCreatedException::pathTaken($path)
                : FileNotCreatedException::unwritable($path);
        }

        $writtenLength = @fwrite($file, $contents);

        fclose($file);

        if (strlen($contents) !== $writtenLength) {
            unlink($path);

            throw FileNotCreatedException::unwritable($path);
        }

        // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        // phpcs:enable WordPress.WP.AlternativeFunctions.unlink_unlink

        return $path;
    }

    /**
     * the closure is static, so the file sees neither `$this` nor any variable
     * of its caller. a symbol counts as the file's own where reflection places
     * it in the file's real path, so a class autoloaded while the file runs,
     * or an anonymous one, does not
     */
    #[Override]
    public function value(string $path): mixed
    {
        // where no file is at the path, require throws the error
        // it would throw anyway
        $file    = realpath($path);
        $key     = false === $file ? $path : $file;
        $outcome = $this->outcomes[$key] ?? null;

        if (null !== $outcome) {
            if (array_key_exists('thrown', $outcome)) {
                throw $outcome['thrown'];
            }

            return $outcome['value'];
        }

        $this->opcache->forget($path);

        $before = self::declared();

        try {
            $value = (static fn(string $path): mixed => require $path)($path);
        } catch (Throwable $thrown) {
            if (self::declaresIn($key, $before)) {
                $this->outcomes[$key] = ['thrown' => $thrown];
            }

            throw $thrown;
        }

        if (self::declaresIn($key, $before)) {
            $this->outcomes[$key] = ['value' => $value];
        }

        return $value;
    }

    /**
     * an entry of a directory, joined to it by one separator
     */
    private static function path(string $directory, string $name): string
    {
        return rtrim($directory, '/\\') . '/' . $name;
    }

    /**
     * the named classes, interfaces, traits, enums and functions of the process
     *
     * @return array{classes: list<string>, functions: list<string>}
     */
    private static function declared(): array
    {
        return [
            'classes' => [
                ...get_declared_classes(),
                ...get_declared_interfaces(),
                ...get_declared_traits(),
            ],
            'functions' => get_defined_functions()['user'],
        ];
    }

    /**
     * whether the file, by its real path,
     * declared a named symbol since the process held those given
     *
     * @param array{classes: list<string>, functions: list<string>} $before
     */
    private static function declaresIn(string $file, array $before): bool
    {
        $after = self::declared();

        foreach (array_diff($after['classes'], $before['classes']) as $class) {
            /** @var class-string $class */
            $reflection = new ReflectionClass($class);

            if (
                ! $reflection->isAnonymous()
                && $reflection->getFileName() === $file
            ) {
                return true;
            }
        }

        foreach (array_diff(
            $after['functions'],
            $before['functions'],
        ) as $function) {
            try {
                $reflection = new ReflectionFunction($function);
            } catch (ReflectionException $exception) {
                // PHP has just listed the function as defined
                throw new LogicException(
                    sprintf(
                        'function %s is defined but cannot be reflected',
                        $function,
                    ),
                    0,
                    $exception,
                );
            }

            if ($reflection->getFileName() === $file) {
                return true;
            }
        }

        return false;
    }
}
