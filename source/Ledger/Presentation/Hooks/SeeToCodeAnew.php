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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\ForgetSeenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\Events\RunFinished;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * has the site of this process see to its code anew
 * once a run of any kind finished there (`ForgetSeenCode`).
 * a failure is logged and leaves the run as it ended:
 * code stays seen for a limited time (`SeenFingerprints`),
 * so the site sees to it later all the same
 */
final readonly class SeeToCodeAnew
{
    /**
     * @param Closure(): ForgetSeenCode $forgetSeenCode
     * @param SiteId $siteId the site of this process, which the log names
     */
    public function __construct(
        private Closure $forgetSeenCode,
        private SiteId $siteId,
        private LoggerInterface $logger,
    ) {}

    /**
     * runs before every other listener of the action:
     * one that throws keeps those after it from running
     */
    public function boot(): void
    {
        add_action(
            'mihratsiia_' . RunFinished::name(),
            [$this, 'forget'],
            PHP_INT_MIN,
        );
    }

    public function forget(RunFinished $event): void
    {
        try {
            ($this->forgetSeenCode)()($event->runId);
        } catch (Throwable $exception) {
            $this->logger->error(
                'could not forget the seen code of site {siteId} after run {runId}, so its automatic migrations may be late',
                [
                    'siteId'    => $this->siteId->value,
                    'runId'     => $event->runId->value,
                    'exception' => $exception,
                ],
            );
        }
    }
}
