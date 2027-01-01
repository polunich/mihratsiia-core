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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Infrastructure\StoredMembers;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use UnexpectedValueException;

/**
 * the extensions a job names, a member of its parameters
 * as its row keeps them: a list of ids, null for every extension
 *
 * @internal
 */
final class StoredExtensionIds
{
    private function __construct() {}

    /**
     * @param list<ExtensionId>|null $extensionIds
     *
     * @return ($extensionIds is null ? null : list<string>)
     */
    public static function encode(?array $extensionIds): ?array
    {
        if (null === $extensionIds) {
            return null;
        }

        return array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );
    }

    /**
     * @return list<ExtensionId>|null
     *
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException when an id breaks its rule
     */
    public static function decode(mixed $stored): ?array
    {
        if (null === $stored) {
            return null;
        }

        if (! is_array($stored) || ! array_is_list($stored)) {
            throw new UnexpectedValueException(
                'the extensions of a job are no list',
            );
        }

        return array_map(
            static fn(mixed $id): ExtensionId
                => new ExtensionId(StoredMembers::text($id)),
            $stored,
        );
    }
}
