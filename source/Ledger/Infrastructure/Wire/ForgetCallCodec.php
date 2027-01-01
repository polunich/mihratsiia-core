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
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Wire\Shapes as MigrationShapes;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;

/**
 * the call that forgets an extension id, for the origin and the job its run
 * records, and its answer, as the wire carries them; the plugin that leaves
 * goes as an owner goes (`Shapes::encodeOwner()`), since the forget compares
 * it byte for byte with the owner the ledger keeps
 *
 * @internal
 *
 * @implements CallCodec<ForgetCall, ForgetReport>
 */
final readonly class ForgetCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return ForgetCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return ForgetCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [
            'extensionId'  => $call->extensionId->value,
            'leavingOwner' => Shapes::encodeOwner($call->leavingOwner),
            'limits'       => Members::encodeLimits($call->limits),
            'origin'       => Members::encodeOrigin($call->origin),
            'jobId'        => $call->jobId->value,
        ];
    }

    #[Override]
    public function decodeCall(array $fields): ForgetCall
    {
        return new ForgetCall(
            MigrationShapes::decodeExtensionId(
                Members::string($fields, 'extensionId'),
                'extensionId',
            ),
            Shapes::decodeOwner(
                $fields['leavingOwner'] ?? null,
                'leavingOwner',
            ),
            Members::decodeLimits($fields['limits'] ?? null),
            Members::decodeOrigin($fields['origin'] ?? null),
            Members::jobId($fields, 'jobId'),
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeForget($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): ForgetReport
    {
        return Shapes::decodeForget($value);
    }
}
