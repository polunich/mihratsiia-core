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

        $paths  = [];
        $prefix = rtrim($directory, '/\\') . '/';

        foreach ($entries as $entry) {
            if ($entry instanceof SplFileInfo && ! $entry->isDir()) {
                $paths[] = $prefix . $entry->getFilename();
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
