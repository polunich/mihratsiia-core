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
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackJobParameters;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use UnexpectedValueException;

/**
 * the parameters of a job that undoes another one on its sites
 * as its row keeps them: the job it undoes and the limits.
 * the platform keeps the filter that names the sites
 *
 * @implements ParametersCodec<RollBackJobParameters>
 */
final readonly class RollBackJobParametersCodec implements ParametersCodec
{
    #[Override]
    public function kind(): string
    {
        return RollBackJobParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return RollBackJobParameters::class;
    }

    #[Override]
    public function encode(Parameters $parameters): array
    {
        return [
            'undoneJobId' => $parameters->undoneJobId->value,
            'limits'      => StoredMembers::limits($parameters->limits),
        ];
    }

    #[Override]
    public function decode(
        array $stored,
        ?Filter $siteFilter,
    ): RollBackJobParameters {
        if (null === $siteFilter) {
            throw new UnexpectedValueException(
                'a job that undoes another one names no sites',
            );
        }

        return new RollBackJobParameters(
            new JobId(
                StoredMembers::integer($stored['undoneJobId'] ?? null),
            ),
            $siteFilter,
            StoredMembers::limitsOf($stored['limits'] ?? null),
        );
    }
}
