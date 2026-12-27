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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status;

use DateTimeImmutable;
use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\NetworkRegistrations;
use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadChangedSite;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\DistinctRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprints;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Variant;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\LaterForm;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StaleChecks;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;

/**
 * reads which checks of the sites are stale (`StaleChecks`),
 * by any process, from what the checks kept of what the sites register:
 * the fingerprint of each registration is read again, as a check reads it
 * (`Fingerprints`), the code of each owner is asked when it changed,
 * and the code the process loaded what it registers (`ReadChangedSite`).
 * a call lists the directories of site migrations of every registration
 * and hashes their files, a cost to weigh before calling it often
 *
 * @internal
 */
final readonly class ReadStaleChecks
{
    public function __construct(
        private Registrations $registrations,
        private RecordedExtensions $recordedExtensions,
        private Fingerprints $fingerprints,
        private StatusSummaries $summaries,
        private InstalledCode $installedCode,
        private Presences $presences,
        private ClockInterface $clock,
        private ReadChangedSite $readChangedSite,
    ) {}

    /**
     * @throws DatabaseException
     */
    public function __invoke(): StaleChecks
    {
        // the records alone: what the code of the process registers
        // is no part of what the checks kept
        $network = new NetworkRegistrations(
            $this->registrations,
            $this->recordedExtensions,
        );
        $distinct = $network->distinct();
        $stale    = [];

        foreach ($distinct as $registration) {
            array_push(
                $stale,
                ...$this->staleVariantsOf($registration, $network),
            );
        }

        return new StaleChecks(
            $stale,
            $this->laterFormsAmong($distinct),
            ($this->readChangedSite)(),
        );
    }

    /**
     * the variants of the registration
     * whose fingerprint is not the one the process reads of it
     *
     * @return list<Variant>
     *
     * @throws LogicException when no check keeps the registration,
     *                        which the records alone never give
     * @throws DatabaseException
     */
    private function staleVariantsOf(
        DistinctRegistration $distinct,
        NetworkRegistrations $network,
    ): array {
        if (null === $distinct->keeperSiteId) {
            throw new LogicException(
                sprintf(
                    'no check keeps the registration of "%s" that was read',
                    $distinct->registration->extensionId->value,
                ),
            );
        }

        $current = $this->fingerprintOf(
            $distinct->registration,
            $distinct->keeperSiteId,
            $network,
        );

        return array_values(
            array_filter(
                $distinct->variants,
                static fn(Variant $variant): bool
                    => true !== $current?->equals($variant->fingerprint),
            ),
        );
    }

    /**
     * the fingerprint the process reads of the registration as it answers;
     * null where the record cannot be read as a run would take it,
     * which no check keeps, so no fingerprint kept is the current one
     *
     * @param SiteId $keeper a site that keeps the registration, whose record
     *                       the extensions it runs after are read from
     *
     * @throws DatabaseException
     */
    private function fingerprintOf(
        Registration $registration,
        SiteId $keeper,
        NetworkRegistrations $network,
    ): ?Fingerprint {
        try {
            $extensions = $network->extensionsOf(
                $keeper,
                [$registration->extensionId],
            );
        } catch (InvalidExtensionException) {
            return null;
        }

        return $this->fingerprints->of($registration, $extensions);
    }

    /**
     * the registrations of the owners whose code changed after the oldest
     * check, each where a check made since the change keeps it
     *
     * @param list<DistinctRegistration> $distinct
     *
     * @return list<LaterForm>
     *
     * @throws DatabaseException
     */
    private function laterFormsAmong(array $distinct): array
    {
        $oldest = $this->summaries->oldestCheckTime();

        if (null === $oldest) {
            return [];
        }

        $now   = $this->clock->now();
        $forms = [];

        foreach ($distinct as $one) {
            $owner = $one->registration->owner;

            // code that is not where wordpress loads it from tells no time
            if (null === $owner) {
                continue;
            }

            $form = $this->laterFormOf(
                $one->registration,
                $owner,
                $this->changeTimeOf($owner, $now),
                $oldest,
            );

            if (null !== $form) {
                $forms[] = $form;
            }
        }

        return $forms;
    }

    /**
     * the registration as a form checks made since the change keep;
     * null where every check was made after the second of the change,
     * and where none made since keeps it
     *
     * @param DateTimeImmutable|null $changeTime when the code
     *                                           of the owner changed,
     *                                           null where nothing tells
     *
     * @throws DatabaseException
     */
    private function laterFormOf(
        Registration $registration,
        Owner $owner,
        ?DateTimeImmutable $changeTime,
        DateTimeImmutable $oldestCheckTime,
    ): ?LaterForm {
        if (
            null === $changeTime
            || $oldestCheckTime->getTimestamp() > $changeTime->getTimestamp()
        ) {
            return null;
        }

        $digest = $registration->digest();
        $isKept = $this->registrations->isKeptSince(
            $registration->extensionId,
            $digest,
            $changeTime,
        );

        if (! $isKept) {
            return null;
        }

        return new LaterForm(
            $registration->extensionId,
            $digest,
            $changeTime,
            coversEverySite: $this->presences->isNetworkWide($owner)
                && isset($registration->directories[TargetKind::Site->value]),
        );
    }

    /**
     * when the code of the owner changed: the later of the moment its main
     * file was written and the moment it was activated for the network.
     * a time ahead of the clock is passed over: a file dated so would hide
     * an activation until the clock reaches its date
     *
     * @return DateTimeImmutable|null null where nothing tells
     */
    private function changeTimeOf(
        Owner $owner,
        DateTimeImmutable $now,
    ): ?DateTimeImmutable {
        $latest = null;
        $times  = [
            $this->installedCode->modificationTime($owner),
            $this->presences->networkActivationTime($owner),
        ];

        foreach ($times as $time) {
            if (null === $time || $time > $now) {
                continue;
            }

            if (null === $latest || $time > $latest) {
                $latest = $time;
            }
        }

        return $latest;
    }
}
