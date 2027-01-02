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
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\StoredExtensionIds;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the parameters of a migrate job as its row keeps them:
 * the extensions, the limits, whether its sites are called again
 * and whether it leaves the batched migrations
 *
 * @implements ParametersCodec<MigrateParameters>
 */
final readonly class MigrateParametersCodec implements ParametersCodec
{
    #[Override]
    public function kind(): string
    {
        return MigrateParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return MigrateParameters::class;
    }

    #[Override]
    public function encode(Parameters $parameters): array
    {
        return [
            'extensionIds' => StoredExtensionIds::encode(
                $parameters->extensions,
            ),
            'limits' => StoredMembers::limits(
                $parameters->limits,
            ),
            'callsSitesAgain' => $parameters->callsSitesAgain,
            'leavesBatched'   => $parameters->leavesBatched,
        ];
    }

    #[Override]
    public function decode(
        array $stored,
        ?Filter $siteFilter,
    ): MigrateParameters {
        return new MigrateParameters(
            $siteFilter,
            StoredExtensionIds::decode(
                $stored['extensionIds'] ?? null,
            ),
            StoredMembers::limitsOf($stored['limits'] ?? null),
            callsSitesAgain: StoredMembers::boolean(
                $stored['callsSitesAgain'] ?? null,
            ),
            // absent in a job that version 1.0.0-rc.3 of the core kept,
            // whose run takes the batched migrations
            leavesBatched: StoredMembers::boolean(
                $stored['leavesBatched'] ?? false,
            ),
        );
    }
}
