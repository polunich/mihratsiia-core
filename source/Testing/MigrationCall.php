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

namespace Polunich\Mihratsiia\Core\Testing;

use LogicException;
use Polunich\Mihratsiia\Core\App\Infrastructure\CompositionRoot;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException;

/**
 * runs one call into a migration in a test as a migrate run or a rollback
 * runs it: `up()`, `down()`, `step()`, `stepDown()` or `isApplicable()`.
 * the call runs at the site of the target,
 * or at that of the process where the target is above the sites,
 * and throws where a query of it fails (`Migration`).
 * nothing is recorded: no row of the ledger, no run, and no lock is taken,
 * so the status tells nothing of the call.
 * it needs the database: wordpress is loaded and the core has booted
 *
 * @api
 */
final class MigrationCall
{
    private function __construct() {}

    /**
     * @template T
     *
     * @param Context $context the context of the call, which names the target
     *                         (`MigrationContext::of()`)
     * @param callable(Context): T $call is handed the context:
     *                                   `$migration->up(...)`
     *
     * @return T what the call returned
     *
     * @throws QueryFailedException when a query of the call failed
     * @throws LogicException where wordpress is not loaded
     */
    public static function run(Context $context, callable $call): mixed
    {
        return CompositionRoot::callAtTarget()(
            $context->target,
            static fn(): mixed => $call($context),
        );
    }
}
