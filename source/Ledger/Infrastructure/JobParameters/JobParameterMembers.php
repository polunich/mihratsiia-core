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
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\NetworkPlan;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use UnexpectedValueException;

/**
 * the members the parameters of the ledger's kinds of job share,
 * as the row of a job keeps them: the extensions, the one migration
 * of a repair, the plan of a job of the targets above the sites, the limits,
 * and text, whole numbers and yes or no read strictly
 *
 * @internal
 */
final class JobParameterMembers
{
    private function __construct() {}

    /**
     * @param list<ExtensionId>|null $extensionIds
     *
     * @return list<string>|null
     */
    public static function extensionIds(?array $extensionIds): ?array
    {
        if (null === $extensionIds) {
            return null;
        }

        return array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );
    }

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
                'extensionIds' => array_map(
                    static fn(ExtensionId $extensionId): string
                        => $extensionId->value,
                    $extensions,
                ),
            ];
        }

        return $sites;
    }

    /**
     * @return array{lockWaitSeconds: int, timeLimitSeconds: float|null}
     */
    public static function limits(Limits $limits): array
    {
        return [
            'lockWaitSeconds'  => $limits->lockWaitSeconds,
            'timeLimitSeconds' => $limits->timeLimitSeconds,
        ];
    }

    /**
     * @return list<ExtensionId>|null
     *
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException when an id breaks its rule
     */
    public static function extensionIdsOf(mixed $stored): ?array
    {
        if (null === $stored) {
            return null;
        }

        if (! is_array($stored) || ! array_is_list($stored)) {
            throw new UnexpectedValueException(
                'the extensions of a job are no list',
            );
        }

        return array_map(
            static fn(mixed $id): ExtensionId
                => new ExtensionId(self::text($id)),
            $stored,
        );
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

        return new MigrationName(self::text($stored));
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

            $siteId = self::integer($site['siteId'] ?? null);

            $extensionsBySite[$siteId] = self::extensionIdsOf(
                $site['extensionIds'] ?? null,
            ) ?? [];
        }

        return new NetworkPlan($extensionsBySite);
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function limitsOf(mixed $stored): Limits
    {
        $lockWait = is_array($stored)
            ? ($stored['lockWaitSeconds'] ?? null)
            : null;
        $timeLimit = is_array($stored)
            ? ($stored['timeLimitSeconds'] ?? null)
            : null;

        if (
            ! is_int($lockWait)
            || (null !== $timeLimit && ! is_int($timeLimit) && ! is_float(
                $timeLimit,
            ))
        ) {
            throw new UnexpectedValueException(
                'the limits of a job are not ones a job keeps',
            );
        }

        return new Limits(
            $lockWait,
            null === $timeLimit ? null : (float) $timeLimit,
        );
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function text(mixed $stored): string
    {
        if (! is_string($stored)) {
            throw new UnexpectedValueException(
                'a member of the parameters of a job is no text',
            );
        }

        return $stored;
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function integer(mixed $stored): int
    {
        if (! is_int($stored)) {
            throw new UnexpectedValueException(
                'a member of the parameters of a job is no whole number',
            );
        }

        return $stored;
    }

    /**
     * @throws UnexpectedValueException
     */
    public static function boolean(mixed $stored): bool
    {
        if (! is_bool($stored)) {
            throw new UnexpectedValueException(
                'a member of the parameters of a job is no true or false',
            );
        }

        return $stored;
    }
}
