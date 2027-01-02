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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Walk;

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\DemandedMigrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\ReadUnmetDependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;

/**
 * begins the walk of a migrate run over its targets,
 * the same for one that applies and for one only supposed
 *
 * @internal
 */
final readonly class StartRunWalk
{
    public function __construct(
        private ReadUnmetDependencies $readUnmetDependencies,
        private Presences $presences,
        private Networks $networks,
        private IsBatched $isBatched,
    ) {}

    /**
     * @param list<Target> $targets those of the run, in its order
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function __invoke(
        WalkedRun $run,
        SelectedExtensions $extensions,
        KnownRows $rows,
        array $targets,
        RunScope $scope,
    ): RunWalk {
        $dependencies = ($this->readUnmetDependencies)($extensions, $rows);
        $demanded     = new DemandedMigrations(
            $run,
            $dependencies,
            $rows,
            $this->presences,
            $extensions,
            $this->networks->servedId(),
        );

        foreach ($targets as $target) {
            $demanded->gather($target);
        }

        return new RunWalk(
            $run,
            $extensions,
            $rows,
            $dependencies,
            $demanded,
            $scope,
            $this->isBatched,
        );
    }
}
