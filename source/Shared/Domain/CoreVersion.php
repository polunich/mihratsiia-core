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

namespace Polunich\Mihratsiia\Core\Shared\Domain;

use LogicException;

/**
 * the form of the version of a release of the core: major, minor and patch,
 * with an optional pre-release of `alpha`, `beta` or `rc` and its number,
 * as `1.2.0` or `1.2.0-rc.1`.
 * it is the part of semantic versioning 2.0.0 that `version_compare()`,
 * by which copies of the core and the tables they share compare versions,
 * orders as semantic versioning does, and that composer reads from a tag;
 * a pre-release of other words, in capitals, or with build metadata
 * falls outside it
 */
final readonly class CoreVersion
{
    /**
     * the version, without delimiters or anchors;
     * numbers have no leading zero
     */
    public const string PATTERN = '(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)'
        . '\.(?:0|[1-9]\d*)(?:-(?:alpha|beta|rc)(?:\.(?:0|[1-9]\d*))?)?';

    /**
     * the most characters of a version, which a column of the tables keeps;
     * semantic versioning sets no limit and leaves one to each system,
     * and this is the one of npm's implementation of it, node-semver
     */
    public const int MAXIMUM_LENGTH = 256;

    private function __construct() {}

    /**
     * @throws LogicException when the value is no version of the core
     */
    public static function check(string $value): void
    {
        if (
            strlen($value) > self::MAXIMUM_LENGTH
            || 1 !== preg_match('/\A' . self::PATTERN . '\z/', $value)
        ) {
            throw new LogicException(sprintf(
                'a version of the core is major.minor.patch, with an optional pre-release of "alpha", "beta" or "rc" and its number, up to %d characters, "%s" given',
                self::MAXIMUM_LENGTH,
                $value,
            ));
        }
    }
}
