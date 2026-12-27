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
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\Event;

/**
 * a run of any kind went to its end, recorded finished in the history,
 * whatever it refused and whichever migrations failed in it, as its report
 * tells: `MigrateReport`, `RollBackReport`, `RepairReport`, `HandOverReport`
 * or `ForgetReport` by the kind. a run that a failure of the tables
 * or of a listener cut short publishes none
 *
 * @api
 */
final readonly class RunFinished implements Event
{
    public function __construct(
        public RunId $runId,
        public RunKind $kind,
        public Report $report,
    ) {}

    #[Override]
    public static function name(): string
    {
        return 'migration_run_finished';
    }
}
