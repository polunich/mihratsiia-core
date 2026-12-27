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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Entries;

use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;

/**
 * @internal what an extension's baseline declares, as ledger entries:
 *           recorded by the first migrate run of a network that finds no row
 *           of the extension there, read in their place without recording
 *           until then. the entries of the installation are recorded once,
 *           by the first network to come, and those of another network never.
 *           an entry without a checksum takes the file's current one;
 *           an entry whose file is gone or cannot be read keeps none
 */
final readonly class Baselines
{
    public function __construct(
        private Entries $entries,
        private Networks $networks,
        private Sites $sites,
        private InstallationLock $installationLock,
        private ClockInterface $clock,
    ) {}

    /**
     * records the baseline while it stands in for the extension's ledger rows,
     * every entry of it or none: once the network has a row of the extension
     * its baseline is never read again (`pending()`), so a part of it recorded
     * would leave the rest to run a second time. call it under the lock
     * of the network; one that declares what was applied to the installation
     * takes the lock of the installation as well, since another network
     * may record that at the same time
     *
     * @param LockWait $wait how long to wait for the lock of the installation
     *
     * @throws InvalidExtensionException when the baseline cannot be read,
     *                                   which records none of it
     * @throws LockHeldException when another network holds the lock
     *                           of the installation past the wait,
     *                           which records none of it either
     * @throws LockUnavailableException
     * @throws DatabaseException which records none of it either
     */
    public function record(
        AvailableMigrations $migrations,
        LockWait $wait,
    ): void {
        $pending = $this->pending($migrations->extension);

        if (null === $pending) {
            return;
        }

        if (! $pending->declaresInstallation()) {
            $this->save($migrations, $pending);

            return;
        }

        $this->installationLock->runExclusively(
            fn() => $this->saveStanding($migrations, $pending),
            $wait->remainingSeconds(),
        );
    }

    /**
     * the entries the extension's baseline declares
     * while it stands in for the extension's ledger rows (`pending()`),
     * null where it does not
     *
     * @return array<string, array<string, Entry>>|null as `entriesOf()` gives
     *                                                  them
     *
     * @throws InvalidExtensionException when the author's code
     *                                   of the baseline throws
     * @throws DatabaseException
     */
    public function declaredWhilePending(
        AvailableMigrations $migrations,
    ): ?array {
        $pending = $this->pending($migrations->extension);

        return null === $pending
            ? null
            : $this->entriesOf($migrations, $pending);
    }

    /**
     * what the extension's baseline gives
     * while it stands in for the extension's ledger rows (`standing()`),
     * the author's code asked once; null where the extension has no baseline
     *
     * @throws DatabaseException
     */
    public function pending(Extension $extension): ?PendingBaseline
    {
        if (
            null === $extension->baseline
            || $this->entries->hasAnyOf($extension->id, Scope::Network)
        ) {
            return null;
        }

        return $this->leaving(
            $extension->id,
            $this->read($extension->baseline),
        );
    }

    /**
     * the part of a baseline read before that stands in for the ledger rows
     * of its extension: none once the network has a row of the extension,
     * and what it declares for the installation only while no network
     * recorded a row there
     *
     * @throws DatabaseException
     */
    public function standing(
        ExtensionId $extensionId,
        PendingBaseline $baseline,
    ): ?PendingBaseline {
        return $this->entries->hasAnyOf($extensionId, Scope::Network)
            ? null
            : $this->leaving($extensionId, $baseline);
    }

    /**
     * what the baseline of each extension gives
     * while it stands in for the ledger rows of that extension (`pending()`)
     *
     * @param array<string, Extension> $extensions by extension id
     *
     * @return array<string, PendingBaseline> by extension id, those
     *                                        of the extensions that have one
     *
     * @throws DatabaseException
     */
    public function pendingOf(array $extensions): array
    {
        $baselines = [];

        foreach ($extensions as $id => $extension) {
            $baseline = $this->pending($extension);

            if (null !== $baseline) {
                $baselines[$id] = $baseline;
            }
        }

        return $baselines;
    }

    /**
     * what a baseline gave, as ledger entries of its extension
     *
     * @return array<string, array<string, Entry>> by the target
     *                                             (`Target::key()`),
     *                                             then by migration name
     *
     * @throws InvalidExtensionException when the baseline could not be read
     */
    public function entriesOf(
        AvailableMigrations $migrations,
        PendingBaseline $baseline,
    ): array {
        if (null !== $baseline->failure) {
            throw InvalidExtensionException::unreadableBaseline(
                $migrations->extension->id,
                $baseline->failure,
            );
        }

        $entries = [];
        $now     = $this->clock->now();

        foreach ($baseline->entries as $declared) {
            $target = $declared->target;

            $entries[$target->key()][$declared->migrationName->value]
                = Entry::baseline(
                    new EntryId(
                        new MigrationId(
                            $migrations->extension->id,
                            $declared->migrationName,
                        ),
                        $target,
                    ),
                    $declared->checksum
                    ?? self::currentChecksum(
                        $migrations,
                        $declared->migrationName,
                    ),
                    $declared->applicationTime ?? $now,
                );
        }

        return $entries;
    }

    /**
     * records what of the baseline read before stands under the lock
     * of the installation: another network may have recorded its part
     * of the installation since
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     */
    private function saveStanding(
        AvailableMigrations $migrations,
        PendingBaseline $pending,
    ): void {
        $standing = $this->standing($migrations->extension->id, $pending);

        if (null !== $standing) {
            $this->save($migrations, $standing);
        }
    }

    /**
     * @throws InvalidExtensionException
     * @throws DatabaseException
     */
    private function save(
        AvailableMigrations $migrations,
        PendingBaseline $baseline,
    ): void {
        $entries = $this->entriesOf($migrations, $baseline);

        $this->entries->saveAll(
            array_merge(
                ...array_map(array_values(...), array_values($entries)),
            ),
        );
    }

    /**
     * asks the author's code, at the site of the process,
     * whose options it reads where it names none.
     * a generator runs that code as it is walked, so it is walked whole here:
     * what it throws is the failure of the baseline,
     * an entry refusing its name or checksum included.
     * an entry of another network, or of a site the network does not have,
     * is passed over
     */
    private function read(Baseline $baseline): PendingBaseline
    {
        try {
            $declared = $this->sites->switchBack(
                static fn(): array
                    => iterator_to_array($baseline->entries(), false),
            );
        } catch (Throwable $exception) {
            return PendingBaseline::unreadable(
                ErrorDescription::of($exception),
            );
        }

        return PendingBaseline::declaring(
            array_values(array_filter($declared, $this->hasTarget(...))),
        );
    }

    private function hasTarget(BaselineEntry $entry): bool
    {
        $target = $entry->target;

        if ($target->isSite()) {
            return $this->networks->isOwnOf($target->siteId);
        }

        return $target->networkId?->equals($this->networks->ownId())
            ?? true;
    }

    /**
     * the baseline without what the ledger holds already: another network
     * may have recorded the entries of the installation
     *
     * @throws DatabaseException
     */
    private function leaving(
        ExtensionId $extensionId,
        PendingBaseline $baseline,
    ): PendingBaseline {
        return $this->entries->hasAnyOf($extensionId, Scope::Installation)
            ? $baseline->withoutInstallation()
            : $baseline;
    }

    private static function currentChecksum(
        AvailableMigrations $migrations,
        MigrationName $migrationName,
    ): ?Checksum {
        try {
            return $migrations->file($migrationName)?->checksum();
        } catch (InvalidMigrationFileException) {
            return null;
        }
    }
}
