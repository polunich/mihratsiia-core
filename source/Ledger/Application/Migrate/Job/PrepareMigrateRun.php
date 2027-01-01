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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate\Job;

use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\RequireExtensionSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * the migrate run of the sites a caller names, refused before a job
 * is recorded where none of them is known to run an extension it names
 * (`RequireExtensionSites`)
 *
 * @internal
 */
final readonly class PrepareMigrateRun
{
    /**
     * each extension named has to run on one of the sites at least
     */
    public const SiteRequirement REQUIREMENT = SiteRequirement::Runs;

    public function __construct(
        private RequireExtensionSites $requireExtensionSites,
    ) {}

    /**
     * @param Filter|null $siteFilter null for every site that is not blocked
     * @param list<ExtensionId>|null $extensions null for every extension
     *                                           each site registers
     * @param bool $callsSitesAgain as `MigrateParameters` takes it
     *
     * @throws InvalidExtensionException when none of the sites is known to run
     *                                   an extension; when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(
        ?Filter $siteFilter,
        ?array $extensions,
        Limits $limits,
        bool $callsSitesAgain = true,
    ): MigrateParameters {
        ($this->requireExtensionSites)(
            $extensions,
            SiteFields::covered($siteFilter),
            self::REQUIREMENT,
        );

        return new MigrateParameters(
            $siteFilter,
            $extensions,
            $limits,
            callsSitesAgain: $callsSitesAgain,
        );
    }
}
