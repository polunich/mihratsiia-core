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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Repair;

use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Parameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a repair of the ledger on each site, so it agrees with the files
 *
 * @implements Parameters<RepairReport>
 */
final readonly class RepairParameters implements Parameters
{
    public const string KIND = Area::NAMESPACE_NAME . '/repair';

    public bool $callsSitesAgain;

    /**
     * @param list<ExtensionId>|null $extensions every extension a process
     *                                           of each site loads
     *                                           where it is null
     * @param MigrationName|null $migrationName one migration,
     *                                          every one of the extensions
     *                                          where it is null
     * @param Limits $limits each call is served within them
     */
    public function __construct(
        public ?Filter $siteFilter = null,
        public ?array $extensions = null,
        public ?MigrationName $migrationName = null,
        public Limits $limits = new Limits(),
    ) {
        $this->callsSitesAgain = false;
    }

    #[Override]
    public function kind(): string
    {
        return self::KIND;
    }

    #[Override]
    public function call(
        SiteId $siteId,
        Origin $origin,
        JobId $jobId,
        Limits $budget,
    ): RepairCall {
        return new RepairCall(
            $this->extensions,
            $this->migrationName,
            $this->limits->narrowedTo($budget),
            $origin,
            $jobId,
        );
    }
}
