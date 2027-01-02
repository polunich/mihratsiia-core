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

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\RunScope;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * what a migrate run takes of the migrations of an extension on a target,
 * by its scope (`RunScope`) and where each migration stands there
 *
 * @internal
 */
final readonly class TakenMigrations
{
    /**
     * @param Closure(
     *     MigrationFile,
     *     Target,
     * ): bool $hasUnmetCondition as `WalkedRun::hasUnmetCondition()` tells it
     */
    public function __construct(
        private RunScope $scope,
        private KnownRows $rows,
        private IsBatched $isBatched,
        private Closure $hasUnmetCondition,
    ) {}

    /**
     * the migrations of the extension that the run takes on the target,
     * those it passes over left out; null where it leaves the extension there
     * to an operator
     *
     * @param list<MigrationFile> $considered
     *
     * @return list<MigrationFile>|null in the order given
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function of(
        Extension $extension,
        array $considered,
        Target $target,
    ): ?array {
        $taken = [];

        foreach ($considered as $file) {
            if ($this->isHeld($file, $target)) {
                return null;
            }

            if (! $this->scope->passesOver($extension, $file)) {
                $taken[] = $file;
            }
        }

        if ($this->scope->includes($extension)) {
            return $taken;
        }

        foreach ($taken as $file) {
            if (! ($this->hasUnmetCondition)($file, $target)) {
                return null;
            }
        }

        return $taken;
    }

    /**
     * whether the run stops the extension before the migration,
     * as it leaves the batched ones. one whose condition does not hold
     * is taken all the same: it is recorded skipped and calls no batch
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function stopBefore(MigrationFile $file, Target $target): bool
    {
        return $this->scope->leavesBatched
            && ($this->isBatched)($file)
            && ! ($this->hasUnmetCondition)($file, $target);
    }

    /**
     * whether the migration stands where its extension waits for an operator;
     * its condition is asked where that alone decides
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    private function isHeld(MigrationFile $file, Target $target): bool
    {
        $status = $this->rows->status($file, $target);

        if (! $this->scope->holdsAt($status->state())) {
            return false;
        }

        return ! ($this->hasUnmetCondition)($file, $target)
            || $this->scope->holdsAt($status->skipped()->state());
    }
}
