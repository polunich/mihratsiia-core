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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\JobParameters;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\StartableJobParametersShape;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\PlanNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PlanNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairParameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;

/**
 * the parameters of each kind of job of the ledger
 * a client of the REST API may start.
 * a job of the network alone takes no filter of the sites:
 * its plan chooses them as the client asks for the job
 *
 * @template P of Parameters<object>
 *
 * @implements StartableJobParametersShape<P>
 */
final readonly class StartableRunJobParametersShape implements
    StartableJobParametersShape
{
    /**
     * @param RunJobParametersShape<P> $shape how the REST API writes them
     * @param Closure(array<int|string, mixed>, ?Filter): P $toParameters
     * @param bool $takesSiteFilter whether a client names the sites
     */
    private function __construct(
        private RunJobParametersShape $shape,
        private Closure $toParameters,
        private bool $takesSiteFilter = true,
    ) {}

    /**
     * @return self<CheckParameters>
     */
    public static function check(): self
    {
        return new self(
            new RunJobParametersShape(
                CheckParameters::KIND,
                CheckParameters::class,
                members: [],
                toMembers: static fn(CheckParameters $parameters): array => [],
            ),
            static fn(array $members, ?Filter $siteFilter): CheckParameters
                => new CheckParameters($siteFilter),
        );
    }

    /**
     * @return self<MigrateParameters>
     */
    public static function migrate(): self
    {
        return new self(
            new RunJobParametersShape(
                MigrateParameters::KIND,
                MigrateParameters::class,
                members: [
                    'extensionIds' => self::extensionIdsCodec(
                        'the extensions a migrate run covers, every extension'
                            . ' a process of each site loads where it is null',
                    ),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::migrateMembers(...),
            ),
            self::migrateParameters(...),
        );
    }

    /**
     * @param Closure(): PlanNetworkMigrateRun $plan
     *
     * @return self<MigrateNetworkParameters>
     */
    public static function migrateNetwork(Closure $plan): self
    {
        return new self(
            new RunJobParametersShape(
                MigrateNetworkParameters::KIND,
                MigrateNetworkParameters::class,
                members: [
                    'extensionIds' => self::extensionIdsCodec(
                        'the extensions a migrate run of the network covers,'
                            . ' every extension a site registers'
                            . ' where it is null',
                    ),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::migrateMembers(...),
            ),
            static fn(array $members): MigrateNetworkParameters
                => self::migrateNetworkParameters($plan(), $members),
            takesSiteFilter: false,
        );
    }

    /**
     * @return self<RepairParameters>
     */
    public static function repair(): self
    {
        return new self(
            new RunJobParametersShape(
                RepairParameters::KIND,
                RepairParameters::class,
                members: [
                    'extensionIds' => self::extensionIdsCodec(
                        'the extensions a repair covers, every extension'
                            . ' a process of each site loads where it is null',
                    ),
                    'migrationName'    => self::migrationNameCodec(),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::repairMembers(...),
            ),
            self::repairParameters(...),
        );
    }

    /**
     * @param Closure(): PlanNetworkRepair $plan
     *
     * @return self<RepairNetworkParameters>
     */
    public static function repairNetwork(Closure $plan): self
    {
        return new self(
            new RunJobParametersShape(
                RepairNetworkParameters::KIND,
                RepairNetworkParameters::class,
                members: [
                    'extensionIds' => self::extensionIdsCodec(
                        'the extensions a repair of the network covers,'
                            . ' every extension a site registers'
                            . ' where it is null',
                    ),
                    'migrationName'    => self::migrationNameCodec(),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::repairMembers(...),
            ),
            static fn(array $members): RepairNetworkParameters
                => self::repairNetworkParameters($plan(), $members),
            takesSiteFilter: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function migrateMembers(
        MigrateParameters|MigrateNetworkParameters $parameters,
    ): array {
        return [
            'extensionIds'     => self::extensionIds($parameters->extensions),
            LimitsMember::NAME => LimitsMember::write($parameters->limits),
        ];
    }

    /**
     * @param array<int|string, mixed> $members
     */
    private static function migrateParameters(
        array $members,
        ?Filter $siteFilter,
    ): MigrateParameters {
        return new MigrateParameters(
            $siteFilter,
            self::extensionIdsOf($members['extensionIds'] ?? null),
            LimitsMember::read($members),
        );
    }

    /**
     * @param array<int|string, mixed> $members
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private static function migrateNetworkParameters(
        PlanNetworkMigrateRun $plan,
        array $members,
    ): MigrateNetworkParameters {
        return $plan(
            self::extensionIdsOf($members['extensionIds'] ?? null),
            LimitsMember::read($members),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function repairMembers(
        RepairParameters|RepairNetworkParameters $parameters,
    ): array {
        return [
            'extensionIds'     => self::extensionIds($parameters->extensions),
            'migrationName'    => $parameters->migrationName?->value,
            LimitsMember::NAME => LimitsMember::write($parameters->limits),
        ];
    }

    /**
     * @param array<int|string, mixed> $members
     */
    private static function repairParameters(
        array $members,
        ?Filter $siteFilter,
    ): RepairParameters {
        return new RepairParameters(
            $siteFilter,
            self::extensionIdsOf($members['extensionIds'] ?? null),
            self::migrationNameOf($members['migrationName'] ?? null),
            LimitsMember::read($members),
        );
    }

    /**
     * @param array<int|string, mixed> $members
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private static function repairNetworkParameters(
        PlanNetworkRepair $plan,
        array $members,
    ): RepairNetworkParameters {
        return $plan(
            self::extensionIdsOf($members['extensionIds'] ?? null),
            self::migrationNameOf($members['migrationName'] ?? null),
            LimitsMember::read($members),
        );
    }

    #[Override]
    public function kind(): string
    {
        return $this->shape->kind();
    }

    #[Override]
    public function parametersClass(): string
    {
        return $this->shape->parametersClass();
    }

    #[Override]
    public function codec(): ObjectCodec
    {
        return $this->shape->codec();
    }

    #[Override]
    public function members(Parameters $parameters): array
    {
        return $this->shape->members($parameters);
    }

    #[Override]
    public function takesSiteFilter(): bool
    {
        return $this->takesSiteFilter;
    }

    #[Override]
    public function parameters(array $members, ?Filter $siteFilter): Parameters
    {
        return ($this->toParameters)($members, $siteFilter);
    }

    /**
     * @return DescribedCodec<list<string>|null>
     */
    private static function extensionIdsCodec(
        string $description,
    ): DescribedCodec {
        return new DescribedCodec(
            new NullableCodec(
                new ListCodec(
                    new StringCodec(
                        1,
                        ExtensionId::MAXIMUM_LENGTH,
                        pattern: '^' . ExtensionId::PATTERN . '$',
                    ),
                ),
            ),
            $description,
        );
    }

    /**
     * @return DescribedCodec<string|null>
     */
    private static function migrationNameCodec(): DescribedCodec
    {
        return new DescribedCodec(
            new NullableCodec(
                new StringCodec(
                    1,
                    MigrationName::MAXIMUM_LENGTH,
                    pattern: '^' . MigrationName::PATTERN . '$',
                ),
            ),
            'one migration the repair covers, every migration'
                . ' of the extensions where it is null',
        );
    }

    /**
     * @param list<ExtensionId>|null $extensionIds
     *
     * @return list<string>|null
     */
    private static function extensionIds(?array $extensionIds): ?array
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
     * the ids as the codec read them, each by the rule of an extension id
     *
     * @return list<ExtensionId>|null
     */
    private static function extensionIdsOf(mixed $members): ?array
    {
        if (! is_array($members)) {
            return null;
        }

        return array_map(
            static fn(string $id): ExtensionId => new ExtensionId($id),
            array_values(array_filter($members, is_string(...))),
        );
    }

    /**
     * the name as the codec read it, by the rule of a migration name
     */
    private static function migrationNameOf(mixed $member): ?MigrationName
    {
        return is_string($member) ? new MigrationName($member) : null;
    }
}
