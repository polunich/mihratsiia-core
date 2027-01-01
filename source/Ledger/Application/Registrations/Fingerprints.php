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

use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\ReadUnmetDependencies;
use Polunich\Mihratsiia\Core\Ledger\Domain\Dependencies\UnmetDependency;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtension;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Activation;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\DependencyGraph;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;

/**
 * the fingerprint of a registration, from what the process reads
 * as it is asked: whether the code recorded is installed and still runs
 * on the whole network where it did, whether each directory can be read,
 * and, where the code runs on its site:
 *
 * - whether each dependency the extension declares is met above the sites:
 *   a migration of a site may wait for one that a run of another site applies;
 * - where it has site migrations, registered or declared removed,
 *   the name and checksum of each file of them
 *   and why a run refuses the extension.
 *
 * the files of migrations above the sites are left out:
 * they change no count of a site. nothing here is of one site, so sites
 * whose code registers an extension alike share its fingerprint,
 * unless they register otherwise one it needs
 *
 * @internal
 */
final readonly class Fingerprints
{
    public function __construct(
        private InstalledCode $installedCode,
        private Presences $presences,
        private Files $files,
        private Entries $entries,
        private ReadUnmetDependencies $readUnmetDependencies,
        private Networks $networks,
    ) {}

    /**
     * @param SelectedExtensions $extensions the extensions registered
     *                                       with the one of the registration,
     *                                       as a run would take them
     *
     * @throws LogicException when the extension of the registration
     *                        is not among them
     * @throws DatabaseException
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

        $migrations = $extensions->listed->migrationsOf(
            $registration->extensionId,
        );
        $facts = [
            'owner ' . $this->ownerState($registration),
            ...$this->networkFacts($registration),
            ...$this->directoryFacts(
                $registration,
                $extensions->registered[$id],
                $migrations,
            ),
        ];

        if (Activation::None === $registration->activation) {
            return Fingerprint::of($facts);
        }

        return Fingerprint::of([
            ...$facts,
            ...$this->dependencyFacts($registration, $extensions),
            ...self::siteFacts(
                $registration,
                $migrations,
                $extensions->refused[$id] ?? null,
            ),
        ]);
    }

    /**
     * whether an extension of the whole network runs there
     *
     * @return list<string>
     */
    private function networkFacts(Registration $registration): array
    {
        if (Activation::Network !== $registration->activation) {
            return [];
        }

        return [
            $this->runsOnNetwork($registration)
                ? 'network active'
                : 'network inactive',
        ];
    }

    /**
     * whether each directory registered can be read.
     * where the migrations of the extension are known, each was,
     * and none is read again
     *
     * @return list<string>
     */
    private function directoryFacts(
        Registration $registration,
        Extension $extension,
        ?AvailableMigrations $migrations,
    ): array {
        $facts = [];

        foreach (array_keys($registration->directories) as $kind) {
            $isReadable = null !== $migrations
                || $this->isReadable($extension, TargetKind::from($kind));
            $facts[] = implode(
                ' ',
                ['directory', $kind, $isReadable ? 'readable' : 'unreadable'],
            );
        }

        return $facts;
    }

    /**
     * each migration of a site with its checksum, and why the extension
     * is refused; nothing where the extension has none for a site
     *
     * @return list<string>
     */
    private static function siteFacts(
        Registration $registration,
        ?AvailableMigrations $migrations,
        ?RefusedExtension $refused,
    ): array {
        $hasSiteMigrations
            = isset($registration->directories[TargetKind::Site->value])
                || $registration->declarations->removed->has(TargetKind::Site);

        if (! $hasSiteMigrations) {
            return [];
        }

        $facts = [];

        foreach ($migrations?->files(TargetKind::Site) ?? [] as $file) {
            $facts[] = 'migration ' . $file->name->value . ' '
                . self::checksum($file);
        }

        if (null !== $refused) {
            $facts[] = 'refusal ' . $refused->reason->code;
        }

        return $facts;
    }

    /**
     * whether each dependency the extension declares is met
     * on the network or on the installation, and why it is not.
     * no condition is asked for it: only some processes run the code
     * of the needed migration, and all have to read the same
     *
     * @return list<string>
     *
     * @throws DatabaseException
     */
    private function dependencyFacts(
        Registration $registration,
        SelectedExtensions $extensions,
    ): array {
        $dependencies = DependencyGraph::of(
            [[$registration->extensionId, $registration->declarations]],
        )->all();

        if ([] === $dependencies) {
            return [];
        }

        $rows = new KnownRows(
            new RecordedRows($this->entries, $extensions->declared),
        );
        $unmet   = ($this->readUnmetDependencies)($extensions, $rows);
        $network = Target::network($this->networks->servedId());
        $facts   = [];

        foreach ($dependencies as $dependency) {
            try {
                $one = $unmet->of($dependency, $network);
            } catch (
                InvalidExtensionException
                |ListenerFailedException $exception
            ) {
                throw new LogicException(
                    'a condition was asked for a fingerprint',
                    previous: $exception,
                );
            }

            $facts[] = implode(' ', [
                'dependency',
                $dependency->dependent->label(),
                $dependency->needed->label(),
                self::standing($one),
            ]);
        }

        return $facts;
    }

    private static function standing(?UnmetDependency $unmet): string
    {
        if (null === $unmet) {
            return 'met';
        }

        return ($unmet->mayBeMet ? 'pending ' : 'unmet ') . $unmet->code;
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
