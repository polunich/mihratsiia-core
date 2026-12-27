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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * the fingerprint of a registration, from what the process reads
 * as it is asked: whether the code recorded is installed and still runs
 * on the whole network where it did, whether each directory can be read,
 * and, where the code runs on its site and registers a directory of site
 * migrations, the name and checksum of each of those files and why a run
 * refuses the extension. the files of migrations above the sites are left out:
 * they change no count of a site. nothing here is of one site, so sites
 * whose code registers an extension alike share its fingerprint
 *
 * @internal
 */
final readonly class Fingerprints
{
    public function __construct(
        private InstalledCode $installedCode,
        private Presences $presences,
        private Files $files,
    ) {}

    /**
     * @param SelectedExtensions $extensions the extensions registered
     *                                       with the one of the registration,
     *                                       as a run would take them
     *
     * @throws LogicException when the extension of the registration
     *                        is not among them
     */
    public function of(
        Registration $registration,
        SelectedExtensions $extensions,
    ): Fingerprint {
        $id = $registration->extensionId->value;

        if (! isset($extensions->registered[$id])) {
            throw new LogicException(
                sprintf('the extension "%s" was not read', $id),
            );
        }

        $extension  = $extensions->registered[$id];
        $refused    = $extensions->refused[$id] ?? null;
        $migrations = $extensions->listed[$id] ?? $refused?->migrations;
        $facts      = ['owner ' . $this->ownerState($registration)];

        if (Activation::Network === $registration->activation) {
            $facts[] = 'network '
                . ($this->runsOnNetwork($registration) ? 'active' : 'inactive');
        }

        foreach (array_keys($registration->directories) as $kind) {
            $isReadable = null !== $migrations
                || $this->isReadable($extension, TargetKind::from($kind));
            $facts[] = 'directory ' . $kind . ' '
                . ($isReadable ? 'readable' : 'unreadable');
        }

        if (
            Activation::None === $registration->activation
            || ! isset($registration->directories[TargetKind::Site->value])
        ) {
            return Fingerprint::of($facts);
        }

        foreach ($migrations?->files(TargetKind::Site) ?? [] as $file) {
            $facts[] = 'migration ' . $file->name->value . ' '
                . self::checksum($file);
        }

        if (null !== $refused) {
            $facts[] = 'refusal ' . $refused->reason->code;
        }

        return Fingerprint::of($facts);
    }

    /**
     * whether the code recorded is where wordpress loads it from, and,
     * of code that was not, whether its path names code of its kind since
     */
    private function ownerState(Registration $registration): string
    {
        if (null !== $registration->owner) {
            return $this->installedCode->isInstalled($registration->owner)
                ? 'installed'
                : 'missing';
        }

        $found = $this->installedCode->installedOwner(
            $registration->ownerKind,
            (string) $registration->path,
        );

        return null === $found ? 'unknown' : 'found';
    }

    private function runsOnNetwork(Registration $registration): bool
    {
        return null !== $registration->owner
            && $this->presences->isNetworkWide($registration->owner);
    }

    private function isReadable(Extension $extension, TargetKind $kind): bool
    {
        $directory = $extension->directory($kind);

        return null !== $directory
            && null !== $this->files->inDirectory($directory);
    }

    private static function checksum(MigrationFile $file): string
    {
        try {
            return $file->checksum()->value;
        } catch (InvalidMigrationFileException) {
            return 'unreadable';
        }
    }
}
