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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Identity;

use InvalidArgumentException;

/**
 * a migration among those of every extension:
 * a name is unique within its extension alone
 *
 * @api
 */
final readonly class MigrationId
{
    public function __construct(
        public ExtensionId $extensionId,
        public MigrationName $migrationName,
    ) {}

    /**
     * the migration a label names, as `label()` writes it
     *
     * @internal
     *
     * @throws InvalidArgumentException when the text is no such label,
     *                                  or a part of it breaks its rule
     */
    public static function ofLabel(string $label): self
    {
        $parts = explode('/', $label);

        if (2 !== count($parts)) {
            throw new InvalidArgumentException(
                sprintf(
                    'the label of a migration is <extension id>/<migration name>, "%s" given',
                    $label,
                ),
            );
        }

        return new self(
            new ExtensionId($parts[0]),
            new MigrationName($parts[1]),
        );
    }

    public function equals(self $other): bool
    {
        return $this->extensionId->equals($other->extensionId)
            && $this->migrationName->equals($other->migrationName);
    }

    /**
     * `<extension id>/<migration name>`: neither holds a `/`
     */
    public function label(): string
    {
        return $this->extensionId->value . '/' . $this->migrationName->value;
    }
}
