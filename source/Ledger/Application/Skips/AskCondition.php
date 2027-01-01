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
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallAtTarget;
use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Conditional;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;

/**
 * asks a migration whether it applies on the target of the context.
 * one that is not `Conditional` always does, and so does one applied in part:
 * its own steps may have changed what the condition looks at,
 * and a skip would leave that change half made
 *
 * @internal
 */
final readonly class AskCondition
{
    public function __construct(
        private CallAtTarget $callAtTarget,
    ) {}

    /**
     * @param Entry|null $row the row of the migration on the target,
     *                        null for none
     *
     * @throws QueryFailedException where a query of `isApplicable()` failed
     */
    public function __invoke(
        Migration|Batched $migration,
        Context $context,
        ?Entry $row,
    ): bool {
        if (
            ! $migration instanceof Conditional
            || null !== $row?->applyingCursor()
        ) {
            return true;
        }

        return ($this->callAtTarget)(
            $context->target,
            static fn(): bool => $migration->isApplicable($context),
        );
    }
}
