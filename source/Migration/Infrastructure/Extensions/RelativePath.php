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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions;

/**
 * a directory named from another one,
 * over paths with `/` between their parts, as `wp_normalize_path()` gives them.
 * it reads no file system, so a link in a path is a directory like any other
 *
 * @internal
 */
final class RelativePath
{
    private function __construct() {}

    /**
     * the path as it is named from the base: its parts below the base,
     * behind a `..` for each part of the base it lies outside of,
     * `.` for the base itself.
     * a path of another root,
     * as of another drive, cannot be named from the base and is given as it is
     *
     * @param string $base an absolute path
     * @param string $path an absolute path
     */
    public static function between(string $base, string $path): string
    {
        [$baseRoot, $from] = self::split($base);
        [$pathRoot, $to]   = self::split($path);

        if ($baseRoot !== $pathRoot) {
            return $path;
        }

        $shared = 0;

        while (
            isset($from[$shared], $to[$shared])
            && $from[$shared] === $to[$shared]
        ) {
            ++$shared;
        }

        $parts = [
            ...array_fill(0, count($from) - $shared, '..'),
            ...array_slice($to, $shared),
        ];

        return [] === $parts ? '.' : implode('/', $parts);
    }

    /**
     * the absolute path that `between()` named from the base
     *
     * @param string $base an absolute path
     * @param string $relative a path as `between()` gives one
     */
    public static function resolved(string $base, string $relative): string
    {
        [$relativeRoot, $names] = self::split($relative);

        if ('' !== $relativeRoot) {
            return $relative;
        }

        [$root, $parts] = self::split($base);

        foreach ($names as $name) {
            if ('..' === $name) {
                array_pop($parts);
            } else {
                $parts[] = $name;
            }
        }

        return $root . implode('/', $parts);
    }

    /**
     * what an absolute path starts from, `/` or a drive as `C:/`,
     * nothing for a relative path; and its parts after that,
     * without the empty ones and those that name the directory they are in
     *
     * @return array{string, list<string>}
     */
    private static function split(string $path): array
    {
        $root = '';

        if (1 === preg_match('/^[A-Za-z]:/', $path, $drive)) {
            $root = strtoupper($drive[0]);
            $path = substr($path, 2);
        }

        if (str_starts_with($path, '/')) {
            $root .= '/';
        }

        return [
            $root,
            array_values(array_filter(explode('/', $path), self::isName(...))),
        ];
    }

    /**
     * whether the part of a path names something: an empty one stands
     * between two separators, and `.` names the directory it is in
     */
    private static function isName(string $part): bool
    {
        return '' !== $part && '.' !== $part;
    }
}
