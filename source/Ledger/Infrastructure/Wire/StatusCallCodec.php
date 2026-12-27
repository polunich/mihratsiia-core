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
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusCall;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;

/**
 * the call that reads where the selected migrations stand, and its answer,
 * as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<StatusCall, Status>
 */
final readonly class StatusCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return StatusCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return StatusCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return ['selection' => Shapes::encodeSelection($call->selection)];
    }

    #[Override]
    public function decodeCall(array $fields): StatusCall
    {
        return new StatusCall(
            Shapes::decodeSelection($fields['selection'] ?? null),
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeStatus($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): Status
    {
        return Shapes::decodeStatus($value);
    }
}
