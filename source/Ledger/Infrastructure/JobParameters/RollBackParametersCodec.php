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
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;

/**
 * the parameters of a rollback job as its row keeps them:
 * the migrate run it undoes, the latest where it names none, and the limits
 *
 * @implements ParametersCodec<RollBackParameters>
 */
final readonly class RollBackParametersCodec implements ParametersCodec
{
    #[Override]
    public function kind(): string
    {
        return RollBackParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return RollBackParameters::class;
    }

    #[Override]
    public function encode(Parameters $parameters): array
    {
        return [
            'runId'  => $parameters->runId?->value,
            'limits' => JobParameterMembers::limits($parameters->limits),
        ];
    }

    #[Override]
    public function decode(
        array $stored,
        ?Filter $siteFilter,
    ): RollBackParameters {
        return new RollBackParameters(
            $siteFilter,
            null === ($stored['runId'] ?? null)
                ? null
                : new RunId(JobParameterMembers::integer($stored['runId'])),
            JobParameterMembers::limitsOf($stored['limits'] ?? null),
        );
    }
}
