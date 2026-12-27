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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel;

use Override;
use Polunich\Mihratsiia\Core\Migration\Domain\Conditional;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;

/**
 * a laravel migration that has `down()`. laravel's rollback calls `down()`
 * whatever it holds, an empty one included, and so does this
 *
 * @internal made by `Adapter`
 */
final readonly class ReversibleAdaptedMigration implements
    Migration,
    Conditional,
    Reversible
{
    public function __construct(
        private AdaptedMigration $migration,
    ) {}

    #[Override]
    public function up(Context $context): void
    {
        $this->migration->up($context);
    }

    #[Override]
    public function isApplicable(Context $context): bool
    {
        return $this->migration->isApplicable($context);
    }

    #[Override]
    public function down(Context $context): void
    {
        $this->migration->call('down', $context);
    }
}
