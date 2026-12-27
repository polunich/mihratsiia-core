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
 * a name that one owner gives a place of the platform that holds the names
 * of every owner: a job kind, a call kind, a failure code, a reason code,
 * a schema; its namespace, `/` and its local name, as `platform/lock held`,
 * so that two owners may each have a local name of one spelling.
 * a namespace is written once by its owner,
 * and every name of the owner composes from it. the form is checked,
 * not the owner: a name in another owner's namespace passes
 */
final readonly class QualifiedName
{
    /**
     * the namespace of the names of the platform: those of shared, site and job
     */
    public const string PLATFORM_NAMESPACE = 'platform';

    /**
     * the longest namespace, which leaves a lock
     * its purpose (`Lock\Lock::MAXIMUM_PURPOSE_LENGTH`)
     */
    public const int NAMESPACE_MAXIMUM_LENGTH = 12;

    /**
     * the longest local name a column keeps, a job kind or the module
     * of a schema: the module names the lock of its schema as well,
     * whose purpose adds the 7 of `_schema` to it
     * within the 23 of `Lock\Lock::MAXIMUM_PURPOSE_LENGTH`
     */
    public const int LOCAL_NAME_MAXIMUM_LENGTH = 16;

    /**
     * the longest qualified name a column keeps: a namespace,
     * `/` and a local name of a column
     */
    public const int MAXIMUM_LENGTH
        = self::NAMESPACE_MAXIMUM_LENGTH + 1 + self::LOCAL_NAME_MAXIMUM_LENGTH;

    /**
     * a-z and 0-9: neither `/` nor `_`, so a name splits at its first
     * separator, `namespace/local name` as `namespace_local_name`
     */
    private const string NAMESPACE_PATTERN = '[a-z0-9]{1,'
        . self::NAMESPACE_MAXIMUM_LENGTH . '}';

    /**
     * a local name is printable ASCII but `/`, in the form of its place: words,
     * snake case or one word
     */
    private const string PATTERN = '/^' . self::NAMESPACE_PATTERN
        . '\/[\x20-\x2E\x30-\x7E]+$/D';

    private function __construct() {}

    public static function isNamespace(string $value): bool
    {
        return 1 === preg_match('/^' . self::NAMESPACE_PATTERN . '$/D', $value);
    }

    public static function isQualified(string $value): bool
    {
        return 1 === preg_match(self::PATTERN, $value);
    }

    /**
     * @throws LogicException when the value is no namespace
     */
    public static function checkNamespace(string $value): void
    {
        if (! self::isNamespace($value)) {
            throw new LogicException(
                sprintf(
                    'a namespace is 1 to %d characters of a-z and 0-9, "%s" given',
                    self::NAMESPACE_MAXIMUM_LENGTH,
                    $value,
                ),
            );
        }
    }

    /**
     * @throws LogicException when the value is no qualified name
     */
    public static function check(string $value): void
    {
        if (! self::isQualified($value)) {
            throw new LogicException(
                sprintf(
                    'a qualified name is a namespace of 1 to %d characters of a-z and 0-9, "/" and a local name of printable ASCII without "/", "%s" given',
                    self::NAMESPACE_MAXIMUM_LENGTH,
                    $value,
                ),
            );
        }
    }

    /**
     * @throws LogicException when the value is no qualified name
     */
    public static function namespaceOf(string $value): string
    {
        self::check($value);

        return substr($value, 0, (int) strpos($value, '/'));
    }

    /**
     * @throws LogicException when the value is no qualified name
     */
    public static function localNameOf(string $value): string
    {
        self::check($value);

        return substr($value, (int) strpos($value, '/') + 1);
    }
}
