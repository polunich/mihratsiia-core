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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Baselines;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use IteratorAggregate;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\DeclaredEntries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Scope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\ErrorDescription;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Checksum;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationId;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\InstallationLock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Vendor\Psr\Clock\ClockInterface;
use Throwable;
use Traversable;

/**
 * @internal what an extension's baseline declares, as ledger entries,
 *           by the code of its author or by the history table
 *           of the runner it leaves:
 *           recorded by the first migrate run of a network that finds no row
 *           of the extension there, read in their place without recording
 *           until then. the entries of the installation are recorded once,
 *           by the first network to come, and those of another network never.
 *           the code of an author is asked for every entry each time.
 *           a history table each site has is read for one site at a time,
 *           and for every site of the network by the run that records it alone
 */
final readonly class Baselines
{
    public function __construct(
        private Entries $entries,
        private Networks $networks,
        private Sites $sites,
        private InstallationLock $installationLock,
        private ClockInterface $clock,
        private ReadHistoryTable $readHistoryTable,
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
        $extension = $migrations->extension;
        $baseline  = $extension->baseline;

        if (
            $baseline instanceof HistoryTable
            && self::isOfEachSite($baseline)
        ) {
            $this->addOfNetwork($migrations, $baseline);

            return;
        }

        $pending = $this->pending($extension);

        if (null === $pending) {
            return;
        }

        if (! $pending->declaresInstallation()) {
            $this->add($migrations, $pending);

            return;
        }

        $this->installationLock->runExclusively(
            fn() => $this->addStanding($migrations, $pending),
            $wait->remainingSeconds(),
        );
    }

    /**
     * the entries the extension's baseline declares
     * while it stands in for the extension's ledger rows (`pending()`),
     * null where it does not
     *
     * @param SiteId $siteId the site a history table each site has
     *                       is read for
     *
     * @throws InvalidExtensionException when the baseline cannot be read
     * @throws DatabaseException
     */
    public function declaredWhilePending(
        AvailableMigrations $migrations,
        SiteId $siteId,
    ): ?DeclaredEntries {
        $pending = $this->pendingAt($migrations->extension, $siteId);

        return null === $pending
            ? null
            : $this->entriesOf($migrations, $pending);
    }

    /**
     * what the extension's baseline gives
     * while it stands in for the extension's ledger rows (`standing()`),
     * the author's code asked or the history table read once;
     * null where the extension has no baseline.
     * a history table each site has is read for the site of the process,
     * which serves no other
     *
     * @throws DatabaseException
     */
    public function pending(Extension $extension): ?PendingBaseline
    {
        return $this->pendingAt($extension, $this->sites->servedId());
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
        return $this->hasRowsOnNetwork($extensionId)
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
     * @throws InvalidExtensionException when the baseline could not be read
     */
    public function entriesOf(
        AvailableMigrations $migrations,
        PendingBaseline $baseline,
    ): DeclaredEntries {
        if (null !== $baseline->failure) {
            throw InvalidExtensionException::unreadableBaseline(
                $migrations->extension->id,
                $baseline->failure,
            );
        }

        return new DeclaredEntries(
            self::entries($migrations, $baseline->entries, $this->clock->now()),
            $baseline->siteId,
        );
    }

    /**
     * @throws DatabaseException
     */
    private function pendingAt(
        Extension $extension,
        SiteId $siteId,
    ): ?PendingBaseline {
        if (
            null === $extension->baseline
            || $this->hasRowsOnNetwork($extension->id)
        ) {
            return null;
        }

        return $this->leaving(
            $extension->id,
            $this->read($extension, $extension->baseline, $siteId),
        );
    }

    /**
     * whether the network has a row of the extension,
     * and its baseline no longer stands in for its rows
     *
     * @throws DatabaseException
     */
    private function hasRowsOnNetwork(ExtensionId $extensionId): bool
    {
        return $this->entries->hasAnyOf($extensionId, Scope::Network);
    }

    /**
     * records what of the baseline read before stands under the lock
     * of the installation: another network may have recorded its part
     * of the installation since
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     */
    private function addStanding(
        AvailableMigrations $migrations,
        PendingBaseline $pending,
    ): void {
        $standing = $this->standing($migrations->extension->id, $pending);

        if (null !== $standing) {
            $this->add($migrations, $standing);
        }
    }

    /**
     * @throws InvalidExtensionException
     * @throws DatabaseException
     */
    private function add(
        AvailableMigrations $migrations,
        PendingBaseline $baseline,
    ): void {
        $this->entries->addAll($this->entriesOf($migrations, $baseline)->all());
    }

    /**
     * records what the history table of each site declares, of every site
     * of the network, while the network has no row of the extension:
     * the entries are read as they are written,
     * the tables of one statement at a time, so those of a large network
     * are never held together. they are read anew each time the writes
     * are tried, which a deadlock may ask for
     *
     * @throws InvalidExtensionException when a table cannot be read
     * @throws DatabaseException
     */
    private function addOfNetwork(
        AvailableMigrations $migrations,
        HistoryTable $table,
    ): void {
        if ($this->hasRowsOnNetwork($migrations->extension->id)) {
            return;
        }

        $now  = $this->clock->now();
        $read = fn(): iterable => $this->ofNetwork($migrations, $table, $now);

        $this->entries->addAll(new class ($read) implements IteratorAggregate {
            /**
             * @param Closure(): iterable<Entry> $read
             */
            public function __construct(
                private readonly Closure $read,
            ) {}

            #[Override]
            public function getIterator(): Traversable
            {
                yield from ($this->read)();
            }
        });
    }

    /**
     * @return iterable<Entry> to be walked once
     *
     * @throws InvalidExtensionException when a table cannot be read,
     *                                   as it is walked
     */
    private function ofNetwork(
        AvailableMigrations $migrations,
        HistoryTable $table,
        DateTimeImmutable $now,
    ): iterable {
        $extension = $migrations->extension;

        try {
            foreach (
                $this->readHistoryTable->ofNetwork($extension, $table) as $part
            ) {
                yield from self::entries($migrations, $part, $now);
            }
        } catch (
            DatabaseException
            |InvalidExtensionException
            |InvalidArgumentException $exception
        ) {
            throw InvalidExtensionException::unreadableBaseline(
                $extension->id,
                ErrorDescription::of($exception),
                $exception,
            );
        }
    }

    /**
     * whether each site has a table of its own
     */
    private static function isOfEachSite(HistoryTable $table): bool
    {
        return TargetKind::Site === $table->targetKind;
    }

    /**
     * what the baseline declares, or why it cannot be read:
     * a baseline that cannot be read is never taken for an empty one
     */
    private function read(
        Extension $extension,
        Baseline|HistoryTable $baseline,
        SiteId $siteId,
    ): PendingBaseline {
        return $baseline instanceof HistoryTable
            ? $this->readTable($extension, $baseline, $siteId)
            : $this->ask($baseline);
    }

    /**
     * reads the history table above the sites, or that of the site.
     * a read the database refuses, a directory of the extension
     * that cannot be read and a file of it that breaks the rule
     * of a migration name are the failure of the baseline
     */
    private function readTable(
        Extension $extension,
        HistoryTable $table,
        SiteId $siteId,
    ): PendingBaseline {
        try {
            return PendingBaseline::declaring(
                ($this->readHistoryTable)($extension, $table, $siteId),
                self::isOfEachSite($table) ? $siteId : null,
            );
        } catch (
            DatabaseException
            |InvalidExtensionException
            |InvalidArgumentException $exception
        ) {
            return PendingBaseline::unreadable(
                ErrorDescription::of($exception),
            );
        }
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
    private function ask(Baseline $baseline): PendingBaseline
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
            return $this->networks->servesNetworkOf($target->siteId);
        }

        return $target->networkId?->equals($this->networks->servedId())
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

    /**
     * what a baseline declares, as ledger entries of its extension.
     * an entry without a checksum takes the file's current one;
     * an entry whose file is gone or cannot be read keeps none
     *
     * @param list<BaselineEntry> $declared
     * @param DateTimeImmutable $now the time of an entry that has none
     *
     * @return list<Entry> in the order declared
     */
    private static function entries(
        AvailableMigrations $migrations,
        array $declared,
        DateTimeImmutable $now,
    ): array {
        $entries = [];

        foreach ($declared as $entry) {
            $name = $entry->migrationName;

            $entries[] = Entry::baseline(
                new EntryId(
                    new MigrationId($migrations->extension->id, $name),
                    $entry->target,
                ),
                $entry->checksum ?? self::currentChecksum($migrations, $name),
                $entry->applicationTime ?? $now,
            );
        }

        return $entries;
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
