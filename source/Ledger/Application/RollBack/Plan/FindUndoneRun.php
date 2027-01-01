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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * tells which migrate run a rollback undoes: the one named, or else the latest
 * that applied a versioned migration of an extension the process registers.
 * a ledger that holds no row has none, named or not
 *
 * @internal
 */
final readonly class FindUndoneRun
{
    public function __construct(
        private Registry $registry,
        private Entries $entries,
        private Runs $runs,
    ) {}

    /**
     * @param RunId|null $named null for the latest
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(?RunId $named): ?UndoneRun
    {
        if ($this->entries->isEmpty()) {
            return null;
        }

        $extensions = $this->registry->extensions();
        $runId      = $named ?? $this->runs->lastApplyingId(
            array_map(
                static fn(Extension $extension): ExtensionId => $extension->id,
                $extensions,
            ),
            MigrationName::REPEATABLE_PREFIX,
        );

        return null === $runId ? null : UndoneRun::whole($runId, $extensions);
    }
}
