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

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Infrastructure\StoredMembers;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\NetworkPlan;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\StoredExtensionIds;
use UnexpectedValueException;

/**
 * the members that several of the ledger's kinds of job share,
 * as the row of a job keeps them: the one migration of a repair
 * and the plan of a job of the targets above the sites
 *
 * @internal
 */
final class JobParameterMembers
{
    private function __construct() {}

    /**
     * the plan of a job of the targets above the sites, a site at a time,
     * the lowest first
     *
     * @return list<array{siteId: int, extensionIds: list<string>}>
     */
    public static function plan(NetworkPlan $plan): array
    {
        $sites = [];

        foreach ($plan->extensionsBySite as $siteId => $extensions) {
            $sites[] = [
                'siteId'       => $siteId,
                'extensionIds' => StoredExtensionIds::encode($extensions),
            ];
        }

        return $sites;
    }

    /**
     * the one migration a repair names, null where it names none
     *
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException when the name breaks its rule
     */
    public static function migrationNameOf(mixed $stored): ?MigrationName
    {
        if (null === $stored) {
            return null;
        }

        return new MigrationName(StoredMembers::text($stored));
    }

    /**
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException when an id breaks its rule
     *                                  or a site takes no extension
     */
    public static function planOf(mixed $stored): NetworkPlan
    {
        if (! is_array($stored) || ! array_is_list($stored)) {
            throw new UnexpectedValueException('the plan of a job is no list');
        }

        $extensionsBySite = [];

        foreach ($stored as $site) {
            if (! is_array($site)) {
                throw new UnexpectedValueException(
                    'a site of the plan of a job is no object',
                );
            }

            $siteId = StoredMembers::integer($site['siteId'] ?? null);

            $extensionsBySite[$siteId] = StoredExtensionIds::decode(
                $site['extensionIds'] ?? null,
            ) ?? [];
        }

        return new NetworkPlan($extensionsBySite);
    }
}
