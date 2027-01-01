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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the code of each site registers, as the last check of the site found it:
 * one registration for each site and extension.
 * a method that takes no site id answers for all the sites
 * of the network the process serves
 */
interface Registrations
{
    /**
     * keeps the registrations in place of those kept for the site:
     * one of an extension the site registers no more leaves,
     * one that differs is written
     *
     * @param list<RecordedRegistration> $registrations one for an extension
     *
     * @throws DatabaseException
     */
    public function replace(SiteId $siteId, array $registrations): void;

    /**
     * @return array<array-key, RecordedRegistration> by extension id,
     *                                                in the order of the bytes
     *                                                of the ids
     *
     * @throws DatabaseException
     */
    public function ofSite(SiteId $siteId): array;

    /**
     * @throws DatabaseException
     */
    public function remove(SiteId $siteId): void;

    /**
     * each registration the sites keep with each fingerprint kept with it,
     * once, however many sites keep it so
     *
     * @return list<Variant> in the order of the extension ids,
     *                       then of the digests, then of the fingerprints
     *
     * @throws DatabaseException
     */
    public function variants(): array;

    /**
     * the sites that keep the registration and the fingerprint
     * of the variant, lowest first
     *
     * @param SiteId|null $after the site the answer begins after,
     *                           null to begin with the lowest
     * @param positive-int $limit how many sites at most
     *
     * @return list<SiteId>
     *
     * @throws DatabaseException
     */
    public function sitesOf(Variant $variant, ?SiteId $after, int $limit): array;

    /**
     * whether a site whose last check was made at the moment or later
     * keeps the registration, whatever fingerprint it keeps with it
     *
     * @param string $digest the digest of the registration
     *                       (`Registration::digest()`)
     * @param DateTimeImmutable $moment compared to the second
     *
     * @throws DatabaseException
     */
    public function isKeptSince(
        ExtensionId $extensionId,
        string $digest,
        DateTimeImmutable $moment,
    ): bool;

    /**
     * those of the extensions that a site of any network of the installation
     * keeps as one that migrates automatically
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<ExtensionId> in the order of the bytes of the ids
     *
     * @throws DatabaseException
     */
    public function automaticAmong(array $extensionIds): array;
}
