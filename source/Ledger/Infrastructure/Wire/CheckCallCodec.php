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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\Wire;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;

/**
 * the call that checks the site of the process that serves it,
 * which carries nothing, and its answer, as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<CheckCall, StatusSummary>
 */
final readonly class CheckCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return CheckCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return CheckCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [];
    }

    #[Override]
    public function decodeCall(array $fields): CheckCall
    {
        return new CheckCall();
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeStatusSummary($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): StatusSummary
    {
        return Shapes::decodeStatusSummary($value);
    }
}
