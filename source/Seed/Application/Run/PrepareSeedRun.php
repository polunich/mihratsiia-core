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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Seed\Application\Run;

use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\RequireExtensionSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Seed\Domain\Environment;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\ProductionNotConfirmedException;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedParameters;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * the run of seeds a caller asks for, refused before a job is recorded:
 * on production unless the caller says it is meant,
 * and where no site of it is known to run an extension it names
 *
 * @internal
 */
final readonly class PrepareSeedRun
{
    /**
     * each extension named has to run on one of the sites at least
     */
    public const SiteRequirement REQUIREMENT = SiteRequirement::Runs;

    public function __construct(
        private Environment $environment,
        private RequireExtensionSites $requireExtensionSites,
    ) {}

    /**
     * @param Filter|null $siteFilter null for every site that is not blocked
     * @param bool $isProductionConfirmed whether seeds are to be written
     *                                    on production as well
     *
     * @throws ProductionNotConfirmedException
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
        SeedSelection $selection,
        Limits $limits,
        bool $isProductionConfirmed,
    ): SeedParameters {
        if (! $isProductionConfirmed && $this->environment->isProduction()) {
            throw new ProductionNotConfirmedException();
        }

        ($this->requireExtensionSites)(
            $selection->extensions,
            SiteFields::covered($siteFilter),
            self::REQUIREMENT,
        );

        return new SeedParameters($siteFilter, $selection, $limits);
    }
}
