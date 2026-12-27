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

use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\DistinctRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the sites of the network register,
 * as one process reads it for one answer: what the checks kept
 * (`Registrations`) and, in place of the record of its own site,
 * what its code registers as it answers (`LoadedRegistrations`).
 * a reading of some extensions tells of those alone,
 * as a run named them reads no other.
 * it remembers what it read of a site,
 * so one serves one answer and is not kept past it
 *
 * @internal
 */
final class NetworkRegistrations
{
    /**
     * how many sites that keep a registration are read at a time,
     * as they are asked whether it stands (`Standing`):
     * each part costs one more read of the sites it names,
     * and the lowest site it stands on is in the first part
     * unless as many sites below it stopped running the code since their checks
     */
    public const int SITES_PER_READ = 100;

    /**
     * @var array<int, array<array-key, Registration>> by site,
     *                                                 then by extension id
     */
    private array $kept = [];

    /**
     * @var array<array-key, true>|null the ids of the extensions to read of,
     *                                  null for every one
     */
    private readonly ?array $selected;

    /**
     * @param list<ExtensionId>|null $extensions the extensions to read of,
     *                                           null for every one
     */
    public function __construct(
        private readonly Registrations $registrations,
        private readonly RecordedExtensions $recordedExtensions,
        private readonly ?LoadedRegistrations $loaded = null,
        ?array $extensions = null,
    ) {
        $this->selected = null === $extensions
            ? null
            : self::selected($extensions);
    }

    /**
     * every registration of the extensions read once, however many sites
     * register the extension so
     *
     * @return list<DistinctRegistration> in the order of the extension ids,
     *                                    then of the digests
     *
     * @throws DatabaseException
     */
    public function distinct(): array
    {
        $registrations = [];
        $keepers       = [];
        $variants      = [];

        foreach ($this->registrations->variants() as $variant) {
            if (! $this->selects($variant->extensionId->value)) {
                continue;
            }

            $key = self::key($variant->extensionId, $variant->digest);

            if (! isset($registrations[$key])) {
                $keeper = $this->keeperOf($variant);

                // no site keeps the registration any more
                if (null === $keeper) {
                    continue;
                }

                $id                  = $variant->extensionId->value;
                $registrations[$key] = $this->ofSite($keeper)[$id];
                $keepers[$key]       = $keeper;
            } elseif (! $this->isKeptElsewhere($variant)) {
                continue;
            }

            $variants[$key][] = $variant;
        }

        $loaded = $this->loadedByKey();

        // the ids and the digests in the order of their bytes,
        // as the record sorts them
        $registrations = [...$registrations, ...$loaded];
        ksort($registrations, SORT_STRING);

        $distinct = [];

        foreach ($registrations as $key => $registration) {
            $distinct[] = new DistinctRegistration(
                $registration,
                $variants[$key] ?? [],
                isset($loaded[$key]) ? $this->loaded?->siteId : null,
                $keepers[$key] ?? null,
            );
        }

        return $distinct;
    }

    /**
     * the sites that keep the variant, lowest first,
     * a part at a time and no part past the first that reaches the bound;
     * the site whose loaded code stands in for its record is left out
     *
     * @param SiteId|null $below the site the answer stays below,
     *                           null for every site
     *
     * @return iterable<list<SiteId>>
     *
     * @throws DatabaseException
     */
    public function sitesOf(Variant $variant, ?SiteId $below): iterable
    {
        if (self::reaches($variant->lowestSiteId, $below)) {
            return;
        }

        $after = null;

        do {
            $read = $this->registrations->sitesOf(
                $variant,
                $after,
                self::SITES_PER_READ,
            );
            $siteIds = [];

            foreach ($read as $siteId) {
                if (
                    ! $this->isLoaded($siteId)
                    && ! self::reaches($siteId, $below)
                ) {
                    $siteIds[] = $siteId;
                }
            }

            if ([] !== $siteIds) {
                yield $siteIds;
            }

            // the last site of a part that is full: more may follow it
            $after = $read[self::SITES_PER_READ - 1] ?? null;
        } while (null !== $after && ! self::reaches($after, $below));
    }

    /**
     * the lowest site that keeps the registration of the variant still,
     * whatever fingerprint it keeps with it,
     * as this reading remembers what the sites keep:
     * a check may replace what a site keeps between two reads.
     * the site whose loaded code stands in for its record is left out;
     * null where no site keeps the registration any more
     *
     * @throws DatabaseException
     */
    private function keeperOf(Variant $variant): ?SiteId
    {
        // the lowest site is known without a read of the sites
        if ($this->keeps($variant->lowestSiteId, $variant)) {
            return $variant->lowestSiteId;
        }

        foreach ($this->sitesOf($variant, null) as $siteIds) {
            foreach ($siteIds as $siteId) {
                if ($this->keeps($siteId, $variant)) {
                    return $siteId;
                }
            }
        }

        return null;
    }

    /**
     * what the site registers: what its last check kept, and of the site
     * whose loaded code stands in for its record what that code registers
     *
     * @return array<array-key, Registration> by extension id
     *
     * @throws DatabaseException
     */
    public function ofSite(SiteId $siteId): array
    {
        if (null !== $this->loaded && $this->isLoaded($siteId)) {
            return $this->loaded->registrations;
        }

        return $this->kept[$siteId->value] ??= array_map(
            static fn(RecordedRegistration $recorded): Registration
                => $recorded->registration,
            $this->registrations->ofSite($siteId),
        );
    }

    /**
     * the extensions of the given ids as a migrate run of the site
     * would take them among what the site registers:
     * read from the registrations of the site, each with those it runs after.
     * one that runs after an extension not read of is judged without it,
     * as a run that names the one and not the other judges it
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @throws InvalidExtensionException when the extensions the site registers
     *                                   run after each other in a cycle
     * @throws DatabaseException
     */
    public function extensionsOf(
        SiteId $siteId,
        array $extensionIds,
    ): SelectedExtensions {
        return $this->recordedExtensions
            ->among(
                array_values($this->withThoseBefore($siteId, $extensionIds)),
                $siteId,
            )
            ->only($extensionIds);
    }

    /**
     * the extensions a run of the site takes before the given one: those
     * it runs after there, directly or through another, among those read of
     *
     * @return list<ExtensionId>
     *
     * @throws DatabaseException
     */
    public function precedingIds(
        SiteId $siteId,
        ExtensionId $extensionId,
    ): array {
        $preceding = [];

        foreach (
            $this->withThoseBefore($siteId, [$extensionId]) as $registration
        ) {
            if (! $registration->extensionId->equals($extensionId)) {
                $preceding[] = $registration->extensionId;
            }
        }

        return $preceding;
    }

    /**
     * what the site registers for the given extensions and for those they run
     * after, directly or through another, among those read of
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return array<array-key, Registration> by extension id
     *
     * @throws DatabaseException
     */
    private function withThoseBefore(
        SiteId $siteId,
        array $extensionIds,
    ): array {
        $kept = $this->ofSite($siteId);
        $part = [];
        $next = array_map(
            static fn(ExtensionId $extensionId): string => $extensionId->value,
            $extensionIds,
        );

        while ([] !== $next) {
            $id           = array_pop($next);
            $registration = $kept[$id] ?? null;

            if (
                null === $registration
                || isset($part[$id])
                || ! $this->selects($id)
            ) {
                continue;
            }

            $part[$id] = $registration;

            // PHP keeps an id of digits alone as an integer key
            foreach (array_keys($registration->after) as $other) {
                $next[] = (string) $other;
            }
        }

        return $part;
    }

    /**
     * @return array<string, Registration> what the loaded code registers,
     *                                     by the key of each registration
     */
    private function loadedByKey(): array
    {
        $loaded = [];

        foreach ($this->loaded->registrations ?? [] as $registration) {
            if (! $this->selects($registration->extensionId->value)) {
                continue;
            }

            $key = self::key(
                $registration->extensionId,
                $registration->digest(),
            );
            $loaded[$key] = $registration;
        }

        return $loaded;
    }

    /**
     * whether the site keeps the registration of the variant,
     * as this reading remembers what the site keeps
     *
     * @throws DatabaseException
     */
    private function keeps(SiteId $siteId, Variant $variant): bool
    {
        if ($this->isLoaded($siteId)) {
            return false;
        }

        $kept = $this->ofSite($siteId)[$variant->extensionId->value] ?? null;

        return $variant->digest === $kept?->digest();
    }

    /**
     * whether a site other than the one
     * whose loaded code stands in for its record keeps the variant
     *
     * @throws DatabaseException
     */
    private function isKeptElsewhere(Variant $variant): bool
    {
        return ! $this->isLoaded($variant->lowestSiteId)
            || [] !== $this->registrations->sitesOf(
                $variant,
                $variant->lowestSiteId,
                1,
            );
    }

    /**
     * whether the site is the one whose loaded code stands in for its record
     */
    private function isLoaded(SiteId $siteId): bool
    {
        return true === $this->loaded?->siteId->equals($siteId);
    }

    private function selects(string $extensionId): bool
    {
        return null === $this->selected
            || isset($this->selected[$extensionId]);
    }

    /**
     * @param list<ExtensionId> $extensions
     *
     * @return array<array-key, true>
     */
    private static function selected(array $extensions): array
    {
        $selected = [];

        foreach ($extensions as $extension) {
            $selected[$extension->value] = true;
        }

        return $selected;
    }

    private static function reaches(SiteId $siteId, ?SiteId $bound): bool
    {
        return null !== $bound && $siteId->value >= $bound->value;
    }

    /**
     * an extension id holds no byte of zero, so the two parts
     * never run into each other
     */
    private static function key(ExtensionId $extensionId, string $digest): string
    {
        return $extensionId->value . "\0" . $digest;
    }
}
