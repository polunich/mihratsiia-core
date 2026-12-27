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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Origin;

use InvalidArgumentException;

/**
 * where the work came from and who asked.
 * the user id is the only personal datum kept, 0 for none,
 * and an application password is named by its UUID, never by its secret.
 * an erasure of personal data leaves the user id 0 and no UUID,
 * so a record of an application keeps its entry point without the password
 */
final readonly class Origin
{
    /**
     * the characters of a UUID as `UUID_PATTERN` takes one:
     * its 32 hex digits and the four hyphens between their groups
     */
    public const int UUID_LENGTH = 36;

    private const string UUID_PATTERN
        = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    public function __construct(
        public EntryPoint $entryPoint,
        public int $userId = 0,
        public ?Trigger $trigger = null,
        public ?string $applicationPasswordUuid = null,
    ) {
        if ($userId < 0) {
            throw new InvalidArgumentException(
                sprintf('a user id is not negative, %d given', $userId),
            );
        }

        if ((EntryPoint::Automatic === $entryPoint) !== (null !== $trigger)) {
            throw new InvalidArgumentException(
                'an origin has a trigger exactly when it is automatic',
            );
        }

        if (
            null !== $applicationPasswordUuid
            && EntryPoint::Application !== $entryPoint
        ) {
            throw new InvalidArgumentException(
                'an origin names an application password only where one authenticated it',
            );
        }

        if (
            null !== $applicationPasswordUuid
            && 1 !== preg_match(self::UUID_PATTERN, $applicationPasswordUuid)
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'an application password is named by its UUID, "%s" given',
                    $applicationPasswordUuid,
                ),
            );
        }
    }
}
