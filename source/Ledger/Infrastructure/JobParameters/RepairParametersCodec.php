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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure\JobParameters;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Infrastructure\ParametersCodec;
use Polunich\Mihratsiia\Core\Job\Infrastructure\StoredMembers;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairParameters;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\StoredExtensionIds;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the parameters of a repair job as its row keeps them: the extensions,
 * the one migration where it names one, and the limits
 *
 * @implements ParametersCodec<RepairParameters>
 */
final readonly class RepairParametersCodec implements ParametersCodec
{
    #[Override]
    public function kind(): string
    {
        return RepairParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return RepairParameters::class;
    }

    #[Override]
    public function encode(Parameters $parameters): array
    {
        return [
            'extensionIds' => StoredExtensionIds::encode(
                $parameters->extensions,
            ),
            'migrationName' => $parameters->migrationName?->value,
            'limits'        => StoredMembers::limits($parameters->limits),
        ];
    }

    #[Override]
    public function decode(array $stored, ?Filter $siteFilter): RepairParameters
    {
        return new RepairParameters(
            $siteFilter,
            StoredExtensionIds::decode(
                $stored['extensionIds'] ?? null,
            ),
            JobParameterMembers::migrationNameOf(
                $stored['migrationName'] ?? null,
            ),
            StoredMembers::limitsOf($stored['limits'] ?? null),
        );
    }
}
