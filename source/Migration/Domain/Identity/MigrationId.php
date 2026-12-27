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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Identity;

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
