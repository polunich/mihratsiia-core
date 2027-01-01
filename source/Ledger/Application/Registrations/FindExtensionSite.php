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

use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\SiteRequirement;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Standing;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * finds a site known to meet a requirement of an extension (`SiteRequirement`):
 * the site of the process by what the process loaded,
 * be it a part of the code of the site, as work on that site is done here;
 * any other by what its last check kept, while that still stands (`Standing`).
 * a site whose code changed since its last check
 * may register an extension that nothing here tells of
 *
 * @internal
 */
final readonly class FindExtensionSite
{
    public function __construct(
        private Registrations $registrations,
        private RecordedExtensions $recordedExtensions,
        private ReadLoadedRegistrations $readLoadedRegistrations,
        private Standing $standing,
        private SiteDirectory $siteDirectory,
    ) {}

    /**
     * @param Filter|null $siteFilter the sites to look among,
     *                                null for every site of the network
     *
     * @return SiteId|null the site of the process where it is among them
     *                     and meets the requirement, the lowest otherwise;
     *                     null where none is known to
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(
        ExtensionId $extensionId,
        ?Filter $siteFilter,
        SiteRequirement $requirement,
    ): ?SiteId {
        $network = new NetworkRegistrations(
            $this->registrations,
            $this->recordedExtensions,
            $this->readLoadedRegistrations->ofProcess(),
            [$extensionId],
        );
        $meeting = [];

        foreach ($network->distinct() as $distinct) {
            if (! $requirement->isMetBy($distinct->registration)) {
                continue;
            }

            $processSiteId = $distinct->processSiteId;

            if (
                null !== $processSiteId
                && [] !== $this->kept([$processSiteId], $siteFilter)
            ) {
                return $processSiteId;
            }

            $meeting[] = $distinct;
        }

        $found = [];

        foreach ($meeting as $distinct) {
            foreach ($distinct->variants as $variant) {
                $siteId = $this->standing->siteOf(
                    $distinct->registration,
                    $this->sitesOf($variant, $siteFilter, $network),
                );

                if (null !== $siteId) {
                    $found[] = $siteId->value;
                }
            }
        }

        return [] === $found ? null : new SiteId(min($found));
    }

    /**
     * the sites of the filter that keep the variant, lowest first,
     * a part at a time. each part after the first begins with the next site
     * of the filter, so those between two sites of it are not read
     *
     * @return iterable<list<SiteId>>
     *
     * @throws DatabaseException
     */
    private function sitesOf(
        Variant $variant,
        ?Filter $siteFilter,
        NetworkRegistrations $network,
    ): iterable {
        $parts = $network->sitesInParts(
            $variant,
            fn(SiteId $last): ?SiteId
                => $this->beforeNext($last, $siteFilter),
        );

        foreach ($parts as $recorded) {
            $siteIds = $this->kept($recorded, $siteFilter);

            if ([] !== $siteIds) {
                yield $siteIds;
            }
        }
    }

    /**
     * the id just below the next site of the filter after the given one,
     * null where none is left
     *
     * @throws DatabaseException
     */
    private function beforeNext(SiteId $last, ?Filter $siteFilter): ?SiteId
    {
        $next = $this->siteDirectory->nextAfter($last, $siteFilter);

        return null === $next ? null : new SiteId($next->value - 1);
    }

    /**
     * @param list<SiteId> $siteIds
     *
     * @return list<SiteId> those the filter keeps, lowest first
     *
     * @throws DatabaseException
     */
    private function kept(array $siteIds, ?Filter $siteFilter): array
    {
        if ([] === $siteIds) {
            return [];
        }

        $named = Filter::where(
            SiteFields::id(),
            Comparison::In,
            array_map(
                static fn(SiteId $siteId): int => $siteId->value,
                $siteIds,
            ),
        );
        $page = $this->siteDirectory->find(new Query(
            null === $siteFilter ? $named : Filter::allOf($siteFilter, $named),
        ));

        return array_map(static fn(Site $site): SiteId => $site->id, $page->items);
    }
}
