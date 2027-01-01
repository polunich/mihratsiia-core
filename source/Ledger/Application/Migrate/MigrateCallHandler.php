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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\Check;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Application\NewSites;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\CallHandler;

/**
 * applies what is outstanding, then checks this process's own site,
 * so the network lists it as the migrate run left it:
 * where the run covers this site, and where it covers the network alone,
 * whose run records the baselines and settles the refusals
 * the check of the site keeps.
 * a site this process is creating is not checked:
 * the process may have loaded other code than the site runs,
 * and would keep counts of that code
 *
 * @internal
 *
 * @implements CallHandler<MigrateCall, MigrateReport>
 */
final readonly class MigrateCallHandler implements CallHandler
{
    public function __construct(
        private Migrate $migrate,
        private Check $check,
        private Sites $sites,
        private NewSites $newSites,
    ) {}

    #[Override]
    public function callClass(): string
    {
        return MigrateCall::class;
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    #[Override]
    public function handle(Call $call): MigrateReport
    {
        $report = ($this->migrate)(
            $call->selection,
            $call->limits,
            $call->origin,
            $call->jobId,
        );

        $siteId = $this->sites->servedId();

        $coversSite = $call->selection->includesSite($siteId)
            || $call->selection->isNetworkAlone();

        if ($coversSite && ! $this->newSites->isCreating($siteId)) {
            ($this->check)();
        }

        return $report;
    }
}
