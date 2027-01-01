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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Registrations;

use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;

/**
 * refuses work that names an extension while none of its sites is known
 * to meet what the work requires of one (`FindExtensionSite`):
 * each of them would pass over the id, and the work would succeed
 * with nothing done
 *
 * @internal
 */
final readonly class RequireExtensionSites
{
    public function __construct(
        private FindExtensionSite $findExtensionSite,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions the extensions named,
     *                                           null where none is:
     *                                           each site takes its own
     * @param Filter|null $siteFilter the sites of the work,
     *                                null for every site of the network
     *
     * @throws InvalidExtensionException when none of the sites is known
     *                                   to meet the requirement
     *                                   of an extension;
     *                                   when the code registers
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
    ): void {
        foreach ($extensions ?? [] as $extensionId) {
            $siteId = ($this->findExtensionSite)(
                $extensionId,
                $siteFilter,
                $requirement,
            );

            if (null === $siteId) {
                throw $this->refusal($extensionId, $requirement);
            }
        }
    }

    /**
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function refusal(
        ExtensionId $extensionId,
        SiteRequirement $requirement,
    ): InvalidExtensionException {
        $address = $this->addressOf(
            ($this->findExtensionSite)($extensionId, null, $requirement),
        );

        return match ($requirement) {
            SiteRequirement::Registers
                => InvalidExtensionException::registeredOnNoSite(
                    $extensionId,
                    $address,
                ),
            SiteRequirement::Runs => InvalidExtensionException::runOnNoSite(
                $extensionId,
                $address,
            ),
        };
    }

    /**
     * @return string|null null where there is no site, and where the site
     *                     was deleted since it was found
     *
     * @throws DatabaseException
     */
    private function addressOf(?SiteId $siteId): ?string
    {
        if (null === $siteId) {
            return null;
        }

        $site = $this->siteDirectory->load([$siteId])[$siteId->value] ?? null;

        return $site?->url;
    }
}
