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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Dependencies;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;

/**
 * begins a reading of what the migrations of some extensions wait for
 * on the targets of the network of this process
 *
 * @internal
 */
final readonly class ReadUnmetDependencies
{
    public function __construct(
        private Presences $presences,
        private Entries $entries,
        private UnappliedRemovals $unappliedRemovals,
        private Networks $networks,
    ) {}

    public function __invoke(
        SelectedExtensions $extensions,
        KnownRows $rows,
    ): UnmetDependencies {
        return new UnmetDependencies(
            $extensions,
            $rows,
            $this->presences,
            $this->entries,
            $this->unappliedRemovals,
            $this->networks->servedId(),
        );
    }
}
