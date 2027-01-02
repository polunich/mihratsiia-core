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
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;

/**
 * the call that applies what is outstanding, within its limits, for the origin
 * and the job its run records, and its answer, as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<MigrateCall, MigrateReport>
 */
final readonly class MigrateCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return MigrateCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return MigrateCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [
            'selection'     => Shapes::encodeSelection($call->selection),
            'limits'        => Members::encodeLimits($call->limits),
            'origin'        => Members::encodeOrigin($call->origin),
            'jobId'         => $call->jobId->value,
            'leavesBatched' => $call->leavesBatched,
        ];
    }

    #[Override]
    public function decodeCall(array $fields): MigrateCall
    {
        return new MigrateCall(
            Shapes::decodeSelection($fields['selection'] ?? null),
            Members::decodeLimits($fields['limits'] ?? null),
            Members::decodeOrigin($fields['origin'] ?? null),
            Members::jobId($fields, 'jobId'),
            // absent in a call that version 1.0.0-rc.3 of the core sends,
            // whose run takes the batched migrations
            leavesBatched: Members::nullableBoolean(
                $fields,
                'leavesBatched',
            ) ?? false,
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeMigrateReport($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): MigrateReport
    {
        return Shapes::decodeMigrateReport($value);
    }
}
