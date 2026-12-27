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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;

/**
 * the key of a row of the ledger: one migration on one target
 *
 * @internal
 */
final readonly class EntryId
{
    public function __construct(
        public MigrationId $migrationId,
        public Target $target,
    ) {}

    /**
     * the id of the row as one text,
     * `<target>~<extension id>~<migration name>`, the target
     * as `Target::key()` names it. none of the three holds a `~`,
     * so they never run into each other
     */
    public function key(): string
    {
        return sprintf(
            '%s~%s~%s',
            $this->target->key(),
            $this->migrationId->extensionId->value,
            $this->migrationId->migrationName->value,
        );
    }

    /**
     * `<extension id>/<migration name>@<target>`
     */
    public function label(): string
    {
        return $this->migrationId->label() . '@' . $this->target->label();
    }
}
