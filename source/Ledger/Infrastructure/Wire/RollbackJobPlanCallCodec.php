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
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedPart;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollbackJobPlanCall;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;
use UnexpectedValueException;

/**
 * the call that reads what a rollback of a job would undo of parts of it,
 * and its answer, as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<RollbackJobPlanCall, JobRollbackPlan>
 */
final readonly class RollbackJobPlanCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return RollbackJobPlanCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return RollbackJobPlanCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [
            'undoneJobId' => $call->undoneJobId->value,
            'parts'       => array_map(self::encodePart(...), $call->parts),
        ];
    }

    #[Override]
    public function decodeCall(array $fields): RollbackJobPlanCall
    {
        return new RollbackJobPlanCall(
            Members::jobId($fields, 'undoneJobId'),
            array_map(
                self::decodePart(...),
                Members::list($fields['parts'] ?? null, 'parts'),
            ),
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return array_map(Shapes::encodeRollbackPlan(...), $answer->plans);
    }

    #[Override]
    public function decodeAnswer(mixed $value): JobRollbackPlan
    {
        return new JobRollbackPlan(array_map(
            Shapes::decodeRollbackPlan(...),
            Members::list($value, 'plans'),
        ));
    }

    /**
     * @return array<string, int|null>
     */
    private static function encodePart(AppliedPart $part): array
    {
        return [
            'runId'           => $part->runId->value,
            'executingSiteId' => $part->executingSiteId->value,
            'changedSiteId'   => $part->changedSiteId?->value,
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function decodePart(mixed $value): AppliedPart
    {
        $fields        = Members::of($value, 'part');
        $changedSiteId = Members::nullableInteger($fields, 'changedSiteId');

        return new AppliedPart(
            Shapes::runId($fields, 'runId'),
            Members::siteId($fields, 'executingSiteId'),
            null === $changedSiteId
                ? null
                : Members::siteId($fields, 'changedSiteId'),
        );
    }
}
