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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Events;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\Event;

/**
 * a migration, or the undoing of one, began on its target,
 * its row recorded running or rolling back
 *
 * @api
 */
final readonly class MigrationStarted implements Event
{
    public function __construct(
        public MigrationId $migrationId,
        public Target $target,
        public Direction $direction,
    ) {}

    #[Override]
    public static function name(): string
    {
        return 'migration_started';
    }
}
