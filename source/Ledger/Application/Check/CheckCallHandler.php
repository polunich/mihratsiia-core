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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Check;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Domain\CallHandler;

/**
 * checks this process's own site (`Check`)
 *
 * @internal
 *
 * @implements CallHandler<CheckCall, StatusSummary>
 */
final readonly class CheckCallHandler implements CallHandler
{
    public function __construct(
        private Check $check,
    ) {}

    #[Override]
    public function callClass(): string
    {
        return CheckCall::class;
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    #[Override]
    public function handle(Call $call): StatusSummary
    {
        return ($this->check)();
    }
}
