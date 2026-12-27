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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Forget;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\Check;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\CallHandler;

/**
 * forgets an extension id, then checks this process's own site,
 * so the network lists the site as the forget left it
 *
 * @internal
 *
 * @implements CallHandler<ForgetCall, ForgetReport>
 */
final readonly class ForgetCallHandler implements CallHandler
{
    public function __construct(
        private Forget $forget,
        private Check $check,
    ) {}

    #[Override]
    public function callClass(): string
    {
        return ForgetCall::class;
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws LockHeldException
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    #[Override]
    public function handle(Call $call): ForgetReport
    {
        $report = ($this->forget)(
            $call->extensionId,
            $call->leavingOwner,
            $call->limits->lockWaitSeconds,
            $call->origin,
            $call->jobId,
        );
        ($this->check)();

        return $report;
    }
}
