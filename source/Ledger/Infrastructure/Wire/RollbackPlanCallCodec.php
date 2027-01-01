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
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlanCall;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;

/**
 * the call that reads what a rollback would undo, and its answer,
 * as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<RollbackPlanCall, RollbackPlan>
 */
final readonly class RollbackPlanCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return RollbackPlanCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return RollbackPlanCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return ['runId' => $call->runId?->value];
    }

    #[Override]
    public function decodeCall(array $fields): RollbackPlanCall
    {
        return new RollbackPlanCall(Shapes::nullableRunId($fields, 'runId'));
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeRollbackPlan($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): RollbackPlan
    {
        return Shapes::decodeRollbackPlan($value);
    }
}
