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
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\Event;

/**
 * a run of any kind began, recorded in the history,
 * which tells by its id who asked for it and in what job. a check is no run;
 * a rollback that finds no migrate run to undo and a repair
 * of an empty ledger record none
 *
 * @api
 */
final readonly class RunStarted implements Event
{
    public function __construct(
        public RunId $runId,
        public RunKind $kind,
    ) {}

    #[Override]
    public static function name(): string
    {
        return 'migration_run_started';
    }
}
