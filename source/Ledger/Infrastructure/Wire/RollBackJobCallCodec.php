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
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackJobCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;

/**
 * the call that undoes a run of a job, for the origin and the job its run
 * records, and its answer, as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<RollBackJobCall, RollBackReport>
 */
final readonly class RollBackJobCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return RollBackJobCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return RollBackJobCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [
            'undoneJobId' => $call->undoneJobId->value,
            'selection'   => Shapes::encodeSelection($call->selection),
            'limits'      => Members::encodeLimits($call->limits),
            'origin'      => Members::encodeOrigin($call->origin),
            'jobId'       => $call->jobId->value,
        ];
    }

    #[Override]
    public function decodeCall(array $fields): RollBackJobCall
    {
        return new RollBackJobCall(
            Members::jobId($fields, 'undoneJobId'),
            Shapes::decodeSelection($fields['selection'] ?? null),
            Members::decodeLimits($fields['limits'] ?? null),
            Members::decodeOrigin($fields['origin'] ?? null),
            Members::jobId($fields, 'jobId'),
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeRollBackReport($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): RollBackReport
    {
        return Shapes::decodeRollBackReport($value);
    }
}
