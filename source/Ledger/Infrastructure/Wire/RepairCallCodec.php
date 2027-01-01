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
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Wire\Shapes as MigrationShapes;
use Polunich\Mihratsiia\Core\Site\Domain\Call;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\CallCodec;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Members;
use UnexpectedValueException;

/**
 * the call that makes the ledger agree with the files, for the origin
 * and the job its run records, and its answer, as the wire carries them
 *
 * @internal
 *
 * @implements CallCodec<RepairCall, RepairReport>
 */
final readonly class RepairCallCodec implements CallCodec
{
    #[Override]
    public function kind(): string
    {
        return RepairCall::KIND;
    }

    #[Override]
    public function callClass(): string
    {
        return RepairCall::class;
    }

    #[Override]
    public function encodeCall(Call $call): array
    {
        return [
            'extensionIds'  => MigrationShapes::encodeExtensionIds($call->extensions),
            'migrationName' => $call->migrationName?->value,
            'limits'        => Members::encodeLimits($call->limits),
            'origin'        => Members::encodeOrigin($call->origin),
            'jobId'         => $call->jobId->value,
            'targetKinds'   => self::encodeTargetKinds($call->targetKinds),
        ];
    }

    #[Override]
    public function decodeCall(array $fields): RepairCall
    {
        return new RepairCall(
            MigrationShapes::decodeExtensionIds(
                $fields['extensionIds'] ?? null,
                'extensionIds',
            ),
            Shapes::nullableMigrationName($fields, 'migrationName'),
            Members::decodeLimits($fields['limits'] ?? null),
            Members::decodeOrigin($fields['origin'] ?? null),
            Members::jobId($fields, 'jobId'),
            self::targetKinds($fields['targetKinds'] ?? null),
        );
    }

    #[Override]
    public function encodeAnswer(object $answer): mixed
    {
        return Shapes::encodeRepair($answer);
    }

    #[Override]
    public function decodeAnswer(mixed $value): RepairReport
    {
        return Shapes::decodeRepair($value);
    }

    /**
     * @param list<TargetKind>|null $targetKinds
     *
     * @return list<string>|null null for every kind
     */
    private static function encodeTargetKinds(?array $targetKinds): ?array
    {
        if (null === $targetKinds) {
            return null;
        }

        return array_map(
            static fn(TargetKind $kind): string => $kind->value,
            $targetKinds,
        );
    }

    /**
     * @return non-empty-list<TargetKind>|null null for every kind
     *
     * @throws UnexpectedValueException
     */
    private static function targetKinds(mixed $value): ?array
    {
        if (null === $value) {
            return null;
        }

        $targetKinds = Members::enums(TargetKind::class, $value, 'targetKinds');

        if ([] === $targetKinds) {
            throw new UnexpectedValueException('targetKinds holds no kind');
        }

        return $targetKinds;
    }
}
