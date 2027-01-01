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
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverParameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the parameters of a hand-over job as its row keeps them: the site,
 * from which the job derives the filter its row keeps beside them,
 * the extension and the limits
 *
 * @implements ParametersCodec<HandOverParameters>
 */
final readonly class HandOverParametersCodec implements ParametersCodec
{
    #[Override]
    public function kind(): string
    {
        return HandOverParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return HandOverParameters::class;
    }

    #[Override]
    public function encode(Parameters $parameters): array
    {
        return [
            'siteId'      => $parameters->siteId->value,
            'extensionId' => $parameters->extensionId->value,
            'limits'      => StoredMembers::limits($parameters->limits),
        ];
    }

    #[Override]
    public function decode(
        array $stored,
        ?Filter $siteFilter,
    ): HandOverParameters {
        return new HandOverParameters(
            new SiteId(StoredMembers::integer($stored['siteId'] ?? null)),
            new ExtensionId(
                StoredMembers::text($stored['extensionId'] ?? null),
            ),
            StoredMembers::limitsOf($stored['limits'] ?? null),
        );
    }
}
