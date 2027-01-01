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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Creation;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * a migration whose file is about to be written (`MigrationWriter`)
 *
 * @api
 */
final readonly class NewMigration
{
    /**
     * how often it applies, as its name says
     */
    public MigrationCategory $category;

    /**
     * @internal
     *
     * @param TargetKind $targetKind what it applies to
     * @param bool $isReversible whether its file has a `down()`
     *
     * @throws InvalidArgumentException when a repeatable one is reversible
     */
    public function __construct(
        public MigrationId $id,
        public TargetKind $targetKind,
        public bool $isReversible,
    ) {
        $this->category = MigrationCategory::fromName($id->migrationName);

        if (
            MigrationCategory::Repeatable === $this->category
            && $isReversible
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'migration %s is repeatable and cannot be reversible: a rollback leaves a repeatable migration applied, so its down() would never run',
                    $id->label(),
                ),
            );
        }
    }
}
