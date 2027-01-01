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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\NetworkRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadNetworkRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\DistinctRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Standing;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\NetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Network\RegisteredExtension;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;

/**
 * where every migration above the sites stands (`NetworkStatus`), those
 * of the installation and those of the network, whichever site registers
 * its extension, read by any process: from what the checks of the sites kept
 * of what they register, and from the code of the process for its own site.
 * nothing of the two targets is kept: the files and the rows are read
 * as it is asked, so a migration applied from any site, a file added, altered
 * or gone are told at the next read. read-only and lenient as the status
 * of a site is (`ReadStatus`), and it hashes every applied file of the two
 *
 * - an extension is read where it has something to tell: a registration
 *   of it names a directory of the installation or of the network,
 *   or one of the two holds a row of it;
 * - each registration of it is asked whether it stands and on which site
 *   (`Standing`), a site whose summary tells no process of it answered
 *   (`StatusSummary::$error`), or whose requests wordpress blocks
 *   (`Site::isBlocked()`), chosen only where it stands on no other,
 *   and is read as a migrate run of that site would take the extension
 *   (`ReadStatus::among()`);
 * - what the sites tell of one extension becomes one answer
 *   (`NetworkStatus::of()`)
 *
 * @internal
 */
final readonly class ReadNetworkStatus
{
    public function __construct(
        private ReadNetworkRegistrations $readRegistrations,
        private Standing $standing,
        private ReadStatus $readStatus,
        private Entries $entries,
        private StatusSummaries $summaries,
        private SiteDirectory $siteDirectory,
        private Networks $networks,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions the extensions to read of,
     *                                           each judged as a run that names
     *                                           these alone would judge it;
     *                                           null for every one
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(?array $extensions = null): NetworkStatus
    {
        $registrations = ($this->readRegistrations)($extensions);
        $lowest        = [];

        foreach ($this->telling($registrations->distinct()) as $distinct) {
            $siteId = $this->standingSiteOf(
                $distinct,
                $registrations->sitesOf(...),
            );

            if (null !== $siteId) {
                $lowest[] = [$distinct, $siteId];
            }
        }

        $unreached = $this->unreachedAmong($lowest);
        $bySite    = [];

        foreach ($lowest as [$distinct, $siteId]) {
            if (isset($unreached[$siteId->value])) {
                $siteId = $this->reachedSiteOf($distinct, $registrations)
                    ?? $siteId;
            }

            $bySite[$siteId->value][] = $distinct;
        }

        ksort($bySite);

        $registered = [];

        foreach ($bySite as $siteId => $standing) {
            array_push(
                $registered,
                ...$this->registeredOn(
                    new SiteId($siteId),
                    $standing,
                    $registrations,
                    isUnreached: isset($unreached[$siteId]),
                ),
            );
        }

        return NetworkStatus::of($registered);
    }

    /**
     * the registrations of the extensions that have something to tell
     * of the installation or of the network
     *
     * @param list<DistinctRegistration> $distinct
     *
     * @return list<DistinctRegistration> in the order given
     *
     * @throws DatabaseException
     */
    private function telling(array $distinct): array
    {
        $named  = [];
        $others = [];

        foreach ($distinct as $registration) {
            $id          = $registration->registration->extensionId;
            $directories = $registration->registration->directories;

            if (
                isset($directories[TargetKind::Installation->value])
                || isset($directories[TargetKind::Network->value])
            ) {
                $named[$id->value] = true;
            } else {
                $others[$id->value] = $id;
            }
        }

        $withRow = [];
        $telling = [];
        $unnamed = array_values(array_diff_key($others, $named));
        $targets = Target::aboveSites($this->networks->servedId());

        foreach ($targets as $target) {
            $withRow += $this->entries->at($target, $unnamed);
        }

        foreach ($distinct as $registration) {
            $id = $registration->registration->extensionId->value;

            if (isset($named[$id]) || isset($withRow[$id])) {
                $telling[] = $registration;
            }
        }

        return $telling;
    }

    /**
     * the lowest site the registration stands on: a site whose check kept
     * it, or the site of the process where its code registers it,
     * which is asked nothing
     *
     * @param Closure(
     *     Variant,
     *     ?SiteId,
     * ): iterable<list<SiteId>> $sitesOf the sites that keep a variant, below
     *                                    the site given, as
     *                                    `NetworkRegistrations::sitesOf()`
     *                                    gives them
     *
     * @throws DatabaseException
     */
    private function standingSiteOf(
        DistinctRegistration $distinct,
        Closure $sitesOf,
    ): ?SiteId {
        $lowest = $distinct->processSiteId;

        foreach ($distinct->variants as $variant) {
            $lowest = $this->standing->siteOf(
                $distinct->registration,
                $sitesOf($variant, $lowest),
            ) ?? $lowest;
        }

        return $lowest;
    }

    /**
     * the lowest site the registration stands on that is not unreached
     * (`unreachedOf()`), the site of the process as `standingSiteOf()`
     * takes it; null where it stands on none
     *
     * @throws DatabaseException
     */
    private function reachedSiteOf(
        DistinctRegistration $distinct,
        NetworkRegistrations $registrations,
    ): ?SiteId {
        return $this->standingSiteOf(
            $distinct,
            fn(Variant $variant, ?SiteId $below): iterable
                => $this->reached($registrations->sitesOf($variant, $below)),
        );
    }

    /**
     * @param iterable<list<SiteId>> $parts
     *
     * @return iterable<list<SiteId>> the sites of each part
     *                                that are not unreached (`unreachedOf()`),
     *                                read a part at a time
     *
     * @throws DatabaseException
     */
    private function reached(iterable $parts): iterable
    {
        foreach ($parts as $siteIds) {
            $unreached = $this->unreachedOf($siteIds);
            $reached   = array_values(
                array_filter(
                    $siteIds,
                    static fn(SiteId $siteId): bool
                        => ! isset($unreached[$siteId->value]),
                ),
            );

            if ([] !== $reached) {
                yield $reached;
            }
        }
    }

    /**
     * the sites chosen that are unreached (`unreachedOf()`);
     * the site of the process is none of them, as it answers
     *
     * @param list<array{DistinctRegistration, SiteId}> $chosen
     *
     * @return array<int, true> by site id
     *
     * @throws DatabaseException
     */
    private function unreachedAmong(array $chosen): array
    {
        $others = [];

        foreach ($chosen as [$distinct, $siteId]) {
            if (true !== $distinct->processSiteId?->equals($siteId)) {
                $others[$siteId->value] = $siteId;
            }
        }

        return $this->unreachedOf(array_values($others));
    }

    /**
     * @param list<SiteId> $siteIds
     *
     * @return array<int, true> by site id, the sites a request is expected
     *                          to get no answer of: no process of them answered
     *                          when last asked, or wordpress blocks them
     *
     * @throws DatabaseException
     */
    private function unreachedOf(array $siteIds): array
    {
        $unreached = [];

        foreach ($this->summaries->load($siteIds) as $siteId => $summary) {
            if (null !== $summary->error) {
                $unreached[$siteId] = true;
            }
        }

        foreach ($this->siteDirectory->load($siteIds) as $siteId => $site) {
            if ($site->isBlocked()) {
                $unreached[$siteId] = true;
            }
        }

        return $unreached;
    }

    /**
     * the extensions of the registrations that stand on the site,
     * each with what it tells of the installation and of the network
     * as a run of that site would take it
     *
     * @param list<DistinctRegistration> $standing
     *
     * @return list<RegisteredExtension> in the run order of the site
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function registeredOn(
        SiteId $siteId,
        array $standing,
        NetworkRegistrations $registrations,
        bool $isUnreached,
    ): array {
        $kept         = $registrations->ofSite($siteId);
        $extensionIds = [];

        foreach ($standing as $distinct) {
            $id     = $distinct->registration->extensionId;
            $digest = ($kept[$id->value] ?? null)?->digest();

            // a check may have replaced what the site keeps
            // since the registration was read
            if ($distinct->registration->digest() === $digest) {
                $extensionIds[] = $id;
            }
        }

        if ([] === $extensionIds) {
            return [];
        }

        $extensions = $registrations->extensionsOf($siteId, $extensionIds);
        $status     = $this->readStatus->among(
            Selection::network(),
            $extensions,
        );
        $registered = [];

        $named = array_diff_key($extensions->registered, $extensions->linked);

        foreach ($named as $id => $extension) {
            $registered[] = new RegisteredExtension(
                $extension->id,
                $siteId,
                isRefused: isset($extensions->refused[$id]),
                entries: self::entriesOf($extension->id, $status),
                refusal: self::refusalOf($extension->id, $status),
                precedingIds: $registrations->precedingIds(
                    $siteId,
                    $extension->id,
                ),
                isReached: ! $isUnreached,
                taken: $status->taken,
                waits: self::waitsOf($extension->id, $extensions, $status),
            );
        }

        return $registered;
    }

    /**
     * @return list<StatusEntry>
     */
    private static function entriesOf(
        ExtensionId $extensionId,
        Status $status,
    ): array {
        return array_values(
            array_filter(
                $status->entries,
                static fn(StatusEntry $entry): bool
                    => $entry->id->migrationId->extensionId->equals($extensionId),
            ),
        );
    }

    /**
     * the refusals of the migrations of the extension that wait,
     * and of the extensions not named that they wait for
     *
     * @return list<Refusal>
     */
    private static function waitsOf(
        ExtensionId $extensionId,
        SelectedExtensions $extensions,
        Status $status,
    ): array {
        if (isset($extensions->refused[$extensionId->value])) {
            return [];
        }

        $waits = [];

        foreach ($status->refusals as $refusal) {
            $refusedId = $refusal->extensionId;

            if (
                null !== $refusedId
                && (
                    $refusedId->equals($extensionId)
                    || isset($extensions->linked[$refusedId->value])
                )
            ) {
                $waits[] = $refusal;
            }
        }

        return $waits;
    }

    private static function refusalOf(
        ExtensionId $extensionId,
        Status $status,
    ): ?Refusal {
        return array_find(
            $status->refusals,
            static fn(Refusal $refusal): bool
                => $refusal->subject === $extensionId->value,
        );
    }
}
