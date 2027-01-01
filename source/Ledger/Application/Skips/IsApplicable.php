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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Skips;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\EventBus;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\SilentEventBus;
use Throwable;

/**
 * whether a migrate run would call a migration on a target,
 * or skip it since its condition does not hold (`AskCondition`).
 * one whose file or condition fails counts as called:
 * the run records it failed
 *
 * @internal
 */
final readonly class IsApplicable
{
    private EventBus $eventBus;

    public function __construct(
        private Resolver $resolver,
        private AskCondition $askCondition,
    ) {
        $this->eventBus = new SilentEventBus();
    }

    /**
     * @param Entry|null $row the row of the migration on the target,
     *                        null for none
     *
     * @throws ListenerFailedException when a listener of an event throws
     * @throws DatabaseException
     */
    public function __invoke(
        MigrationFile $file,
        Target $target,
        ?Entry $row,
    ): bool {
        $context = new Context(
            $file->id(),
            $target,
            Direction::Up,
            $this->eventBus,
        );

        try {
            return ($this->askCondition)(
                $this->resolver->resolve($file),
                $context,
                $row,
            );
        } catch (DatabaseException|ListenerFailedException $exception) {
            throw $exception;
        } catch (Throwable) {
            return true;
        }
    }
}
