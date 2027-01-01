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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Registrations;

use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * reads whether the code of this process registers
 * for its site what the last check of the site kept:
 * an extension activated, deactivated or registered otherwise since the check,
 * which nothing kept can tell (`ReadLoadedRegistrations`)
 *
 * @internal
 */
final readonly class ReadChangedSite
{
    public function __construct(
        private ReadLoadedRegistrations $readLoadedRegistrations,
        private Registrations $registrations,
        private Sites $sites,
    ) {}

    /**
     * @return SiteId|null the site of the process where its code registers
     *                     otherwise than kept, one never checked included;
     *                     null where the two agree or are not compared
     *
     * @throws DatabaseException
     */
    public function __invoke(): ?SiteId
    {
        try {
            $loaded = ($this->readLoadedRegistrations)();
        } catch (InvalidExtensionException|ListenerFailedException) {
            // a check is kept only where the code registered to its end,
            // so what it kept is not what the code registers any more
            return $this->sites->servedId();
        }

        if (null === $loaded) {
            return null;
        }

        $registered = array_map(
            static fn(Registration $registration): string
                => $registration->digest(),
            $loaded->registrations,
        );

        ksort($registered, SORT_STRING);

        return $this->keptDigests($loaded->siteId) === $registered
            ? null
            : $loaded->siteId;
    }

    /**
     * @return array<array-key, string> the digest of each registration
     *                                  by extension id, in the order
     *                                  of the ids
     *
     * @throws DatabaseException
     */
    private function keptDigests(SiteId $siteId): array
    {
        $digests = [];

        foreach ($this->registrations->ofSite($siteId) as $id => $recorded) {
            $digests[$id] = $recorded->registration->digest();
        }

        return $digests;
    }
}
