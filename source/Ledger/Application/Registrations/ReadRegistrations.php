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

use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\PendingBaseline;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Activation;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedRegistration;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the code of this process registers for its site,
 * an extension at a time, as a check keeps it (`Registration`),
 * each with the fingerprint the process reads for it now (`Fingerprints`).
 * the fingerprint is read from the registrations,
 * not from the code they were made of: any other process reads it so later,
 * and the two agree while nothing changed
 *
 * @internal
 */
final readonly class ReadRegistrations
{
    public function __construct(
        private InstalledCode $installedCode,
        private Presences $presences,
        private RecordedExtensions $recordedExtensions,
        private Fingerprints $fingerprints,
    ) {}

    /**
     * @param SelectedExtensions $extensions every extension the code registers,
     *                                       as a run would take them
     *
     * @return list<RecordedRegistration> in run order
     *
     * @throws InvalidExtensionException when the extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     */
    public function __invoke(
        SiteId $siteId,
        SelectedExtensions $extensions,
    ): array {
        $registrations = $this->registered(
            $siteId,
            $extensions->registered,
            $extensions->baselines,
        );
        $read = $this->recordedExtensions->among(
            $registrations,
            $siteId,
        );
        $recorded = [];

        foreach ($registrations as $registration) {
            $recorded[] = new RecordedRegistration(
                $registration,
                $this->fingerprints->of($registration, $read),
            );
        }

        return $recorded;
    }

    /**
     * what the code registers alone, without what the process reads
     * of each registration
     *
     * @param array<string, Extension> $extensions every extension the code
     *                                             registers, by its id,
     *                                             in run order
     * @param array<string, PendingBaseline> $baselines by extension id,
     *                                                  what the baseline
     *                                                  of each gave
     *                                                  while it stands
     *                                                  in for its rows
     *
     * @return list<Registration> in run order
     */
    public function registered(
        SiteId $siteId,
        array $extensions,
        array $baselines,
    ): array {
        $registrations = [];
        $digests       = [];

        // the extensions come in run order, each after those it runs after,
        // so the digest of each of those is known by its turn
        foreach ($extensions as $id => $extension) {
            $registration = $this->registration(
                $siteId,
                $extension,
                self::after($extension, $digests),
                self::neededExtensions($extension, $extensions),
                ($baselines[$id] ?? null)?->kept(),
            );
            $digests[$id]    = $registration->digest();
            $registrations[] = $registration;
        }

        return $registrations;
    }

    /**
     * @param array<array-key, string|null> $after
     * @param array<array-key, bool> $neededExtensions
     */
    private function registration(
        SiteId $siteId,
        Extension $extension,
        array $after,
        array $neededExtensions,
        ?PendingBaseline $baseline,
    ): Registration {
        $kind       = $extension->presence->ownerKind();
        $path       = $extension->presence->path();
        $owner      = $this->installedCode->installedOwner($kind, $path);
        $activation = $extension->presence->covers($siteId, $this->presences)
            ? Activation::Site
            : Activation::None;

        if (null === $owner) {
            return Registration::ofUninstalledCode(
                $extension->id,
                $kind,
                $path,
                $activation,
                self::directories($extension),
                $after,
                $baseline,
                $extension->declarations,
                $neededExtensions,
            );
        }

        return Registration::ofOwner(
            $extension->id,
            $owner,
            $this->presences->isNetworkWide($owner)
                ? Activation::Network
                : $activation,
            $this->relativeDirectories($owner, $extension),
            $after,
            $baseline,
            $extension->declarations,
            $neededExtensions,
        );
    }

    /**
     * @return array<value-of<TargetKind>, string> each directory
     *                                             the extension registers,
     *                                             named from the code
     *                                             of its owner
     */
    private function relativeDirectories(
        Owner $owner,
        Extension $extension,
    ): array {
        $directories = [];

        foreach (self::directories($extension) as $kind => $directory) {
            $directories[$kind] = $this->installedCode->relativeDirectory(
                $owner,
                $directory,
            );
        }

        return $directories;
    }

    /**
     * @return array<value-of<TargetKind>, string> each directory the extension
     *                                             registers, as registered
     */
    private static function directories(Extension $extension): array
    {
        $directories = [];

        foreach (TargetKind::cases() as $kind) {
            $directory = $extension->directory($kind);

            if (null !== $directory) {
                $directories[$kind->value] = $directory;
            }
        }

        return $directories;
    }

    /**
     * the extensions the extension runs after, in the order of their ids,
     * each with the digest of what the site registers for it
     *
     * @param array<array-key, string> $digests by extension id, those
     *                                          of the extensions before it
     *
     * @return array<array-key, string|null> by extension id
     */
    private static function after(Extension $extension, array $digests): array
    {
        $after = [];

        foreach ($extension->after as $other) {
            $after[$other->value] = $digests[$other->value] ?? null;
        }

        ksort($after, SORT_STRING);

        return $after;
    }

    /**
     * the other extensions a migration of the extension needs one of,
     * each with whether the site registers it
     *
     * @param array<string, Extension> $extensions every extension the code
     *                                             registers, by its id
     *
     * @return array<array-key, bool> by extension id
     */
    private static function neededExtensions(
        Extension $extension,
        array $extensions,
    ): array {
        $needed = [];

        foreach (
            $extension->declarations->dependencies->extensionIds() as $id
        ) {
            if (! $id->equals($extension->id)) {
                $needed[$id->value] = isset($extensions[$id->value]);
            }
        }

        return $needed;
    }
}
