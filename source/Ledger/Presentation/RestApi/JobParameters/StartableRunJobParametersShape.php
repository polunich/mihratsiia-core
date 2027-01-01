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
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\LimitsMember;
use Polunich\Mihratsiia\Core\Job\Presentation\RestApi\Parameters\StartableJobParametersShape;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job\PrepareNetworkMigrateRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareNetworkRepair;
use Polunich\Mihratsiia\Core\Ledger\Application\Repair\PrepareRepair;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairNetworkParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairParameters;
use Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\Migrations\NamedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\DescribedCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Codec\StringCodec;

/**
 * the parameters of each kind of job of the ledger
 * a client of the REST API may start,
 * prepared as the client asks for the job where it may name extensions.
 * a job of the network alone takes no filter of the sites:
 * they are chosen as the client asks for the job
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
     * @param Closure(): PrepareMigrateRun $prepare
     *
     * @return self<MigrateParameters>
     */
    public static function migrate(Closure $prepare): self
    {
        return new self(
            new RunJobParametersShape(
                MigrateParameters::KIND,
                MigrateParameters::class,
                members: [
                    NamedExtensions::NAME => self::extensionIdsCodec(
                        'the extensions a migrate run covers, every extension'
                            . ' a process of each site loads where it is null',
                    ),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::migrateMembers(...),
            ),
            static fn(array $members, ?Filter $siteFilter): MigrateParameters
                => self::migrateParameters($prepare(), $members, $siteFilter),
        );
    }

    /**
     * @param Closure(): PrepareNetworkMigrateRun $prepare
     *
     * @return self<MigrateNetworkParameters>
     */
    public static function migrateNetwork(Closure $prepare): self
    {
        return new self(
            new RunJobParametersShape(
                MigrateNetworkParameters::KIND,
                MigrateNetworkParameters::class,
                members: [
                    NamedExtensions::NAME => self::extensionIdsCodec(
                        'the extensions a migrate run of the network covers,'
                            . ' every extension a site registers'
                            . ' where it is null',
                    ),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::migrateMembers(...),
            ),
            static fn(array $members): MigrateNetworkParameters
                => self::migrateNetworkParameters($prepare(), $members),
            takesSiteFilter: false,
        );
    }

    /**
     * @param Closure(): PrepareRepair $prepare
     *
     * @return self<RepairParameters>
     */
    public static function repair(Closure $prepare): self
    {
        return new self(
            new RunJobParametersShape(
                RepairParameters::KIND,
                RepairParameters::class,
                members: [
                    NamedExtensions::NAME => self::extensionIdsCodec(
                        'the extensions a repair covers, every extension'
                            . ' a process of each site loads where it is null',
                    ),
                    'migrationName'    => self::migrationNameCodec(),
                    LimitsMember::NAME => LimitsMember::codec(),
                ],
                toMembers: self::repairMembers(...),
            ),
            static fn(array $members, ?Filter $siteFilter): RepairParameters
                => self::repairParameters($prepare(), $members, $siteFilter),
        );
    }

    /**
     * @param Closure(): PrepareNetworkRepair $prepare
     *
     * @return self<RepairNetworkParameters>
     */
    public static function repairNetwork(Closure $prepare): self
    {
        return new self(
            new RunJobParametersShape(
                RepairNetworkParameters::KIND,
                RepairNetworkParameters::class,
                members: [
                    NamedExtensions::NAME => self::extensionIdsCodec(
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
                => self::repairNetworkParameters($prepare(), $members),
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
            NamedExtensions::NAME => NamedExtensions::values($parameters->extensions),
            LimitsMember::NAME    => LimitsMember::write($parameters->limits),
        ];
    }

    /**
     * @param array<int|string, mixed> $members
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private static function migrateParameters(
        PrepareMigrateRun $prepare,
        array $members,
        ?Filter $siteFilter,
    ): MigrateParameters {
        return $prepare(
            $siteFilter,
            NamedExtensions::of($members[NamedExtensions::NAME] ?? null),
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
        PrepareNetworkMigrateRun $prepare,
        array $members,
    ): MigrateNetworkParameters {
        return $prepare(
            NamedExtensions::of($members[NamedExtensions::NAME] ?? null),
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
            NamedExtensions::NAME => NamedExtensions::values($parameters->extensions),
            'migrationName'       => $parameters->migrationName?->value,
            LimitsMember::NAME    => LimitsMember::write($parameters->limits),
        ];
    }

    /**
     * @param array<int|string, mixed> $members
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private static function repairParameters(
        PrepareRepair $prepare,
        array $members,
        ?Filter $siteFilter,
    ): RepairParameters {
        return $prepare(
            $siteFilter,
            NamedExtensions::of($members[NamedExtensions::NAME] ?? null),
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
        PrepareNetworkRepair $prepare,
        array $members,
    ): RepairNetworkParameters {
        return $prepare(
            NamedExtensions::of($members[NamedExtensions::NAME] ?? null),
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
                NamedExtensions::codec(),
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
     * the name as the codec read it, by the rule of a migration name
     */
    private static function migrationNameOf(mixed $member): ?MigrationName
    {
        return is_string($member) ? new MigrationName($member) : null;
    }
}
