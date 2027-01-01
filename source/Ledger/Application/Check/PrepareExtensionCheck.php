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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Check;

use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\FindExtensionSite;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * prepares a check of the sites for work that names an extension,
 * where the last checks show no site that meets what the work requires
 * of it (`SiteRequirement`): a deploy may have brought the extension since
 *
 * @internal
 */
final readonly class PrepareExtensionCheck
{
    public function __construct(
        private FindExtensionSite $findExtensionSite,
        private Sites $sites,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions the extensions named,
     *                                           null where none is
     * @param Filter|null $siteFilter the sites of the work, null for every
     *                                site of the network, where the blocked
     *                                ones are not checked
     *
     * @return CheckParameters|null over the sites of the work but the one
     *                              of this process, whose code is loaded here;
     *                              null where a site is known for each
     *                              extension, and where no other site is left
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(
        ?array $extensions,
        ?Filter $siteFilter,
        SiteRequirement $requirement,
    ): ?CheckParameters {
        $isAnyUnknown = $this->isAnyUnknown(
            $extensions ?? [],
            $siteFilter,
            $requirement,
        );

        if (! $isAnyUnknown) {
            return null;
        }

        $others = Filter::allOf(
            SiteFields::covered($siteFilter),
            Filter::not(SiteFields::withId($this->sites->servedId())),
        );

        return null === $this->siteDirectory->nextAfter(null, $others)
            ? null
            : new CheckParameters($others);
    }

    /**
     * @param list<ExtensionId> $extensions
     *
     * @return bool whether none of the sites is known to meet
     *              the requirement of one of them
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function isAnyUnknown(
        array $extensions,
        ?Filter $siteFilter,
        SiteRequirement $requirement,
    ): bool {
        foreach ($extensions as $extensionId) {
            $siteId = ($this->findExtensionSite)(
                $extensionId,
                $siteFilter,
                $requirement,
            );

            if (null === $siteId) {
                return true;
            }
        }

        return false;
    }
}
