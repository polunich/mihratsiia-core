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
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetParameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use UnexpectedValueException;

/**
 * the parameters of a forget job as its row keeps them: the site,
 * from which the job derives the filter its row keeps beside them,
 * the extension, the plugin that leaves and the limits. the location
 * of that plugin goes in as base64, since JSON holds no byte of a path
 * that is no UTF-8, and the forget compares it byte for byte with the owner
 * the ledger keeps
 *
 * @implements ParametersCodec<ForgetParameters>
 */
final readonly class ForgetParametersCodec implements ParametersCodec
{
    #[Override]
    public function kind(): string
    {
        return ForgetParameters::KIND;
    }

    #[Override]
    public function parametersClass(): string
    {
        return ForgetParameters::class;
    }

    #[Override]
    public function encode(Parameters $parameters): array
    {
        $owner = $parameters->leavingOwner;

        return [
            'siteId'       => $parameters->siteId->value,
            'extensionId'  => $parameters->extensionId->value,
            'leavingOwner' => self::storedLeavingOwner($owner),
            'limits'       => StoredMembers::limits($parameters->limits),
        ];
    }

    #[Override]
    public function decode(
        array $stored,
        ?Filter $siteFilter,
    ): ForgetParameters {
        return new ForgetParameters(
            new SiteId(StoredMembers::integer($stored['siteId'] ?? null)),
            new ExtensionId(
                StoredMembers::text($stored['extensionId'] ?? null),
            ),
            self::leavingOwner($stored['leavingOwner'] ?? null),
            StoredMembers::limitsOf($stored['limits'] ?? null),
        );
    }

    /**
     * the plugin that leaves as the row keeps it, its location as base64
     *
     * @return array{kind: string, location: string}|null
     */
    private static function storedLeavingOwner(?Owner $owner): ?array
    {
        if (null === $owner) {
            return null;
        }

        return [
            'kind'     => $owner->kind->value,
            'location' => base64_encode($owner->location),
        ];
    }

    /**
     * @throws UnexpectedValueException
     */
    private static function leavingOwner(mixed $stored): ?Owner
    {
        if (null === $stored) {
            return null;
        }

        $kind = OwnerKind::tryFrom(
            StoredMembers::text(
                is_array($stored) ? ($stored['kind'] ?? null) : null,
            ),
        );
        $location = base64_decode(
            StoredMembers::text(
                is_array($stored) ? ($stored['location'] ?? null) : null,
            ),
            true,
        );

        if (null === $kind || false === $location) {
            throw new UnexpectedValueException(
                'the plugin that leaves is not one a job keeps',
            );
        }

        return new Owner($kind, $location);
    }
}
