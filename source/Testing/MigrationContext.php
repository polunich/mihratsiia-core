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

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Direction;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\SilentEventBus;

/**
 * makes the context a test hands to a migration it calls,
 * without a run around it: nothing is recorded and no hook fires.
 * the test reads what the migration logged from the context
 * (`Context::messages()`). where wordpress is not loaded the test calls
 * the migration itself; on a database it calls it as a run does
 * (`MigrationCall::run()`)
 *
 * @api
 */
final class MigrationContext
{
    /**
     * the migration the context names, of no extension there is:
     * a migration called by a test was found in none
     */
    private const string LABEL = 'test/2026_01_01_000001_test';

    private function __construct() {}

    /**
     * @param Target $target what the migration is told it runs on
     */
    public static function of(Target $target): Context
    {
        return new Context(
            MigrationId::ofLabel(self::LABEL),
            $target,
            Direction::Up,
            new SilentEventBus(),
        );
    }
}
