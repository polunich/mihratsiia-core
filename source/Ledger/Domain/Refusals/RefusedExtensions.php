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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Refusals;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Baselines;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\PendingBaseline;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\RunOrder;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Scan;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the one rule by which a migrate run refuses an extension,
 * asked by the run and by every read that tells what a run would do.
 * an extension is refused where its files cannot be read or are misnamed,
 * its code is not installed or its id is the ledger's
 * for other code (`Ownership`), its baseline cannot be read,
 * a migration it applied or paused on the installation,
 * on the network or on any site of it is invalid (`StatusEntry::isInvalid()`),
 * or it runs after a refused one, directly or through another
 *
 * @internal
 */
final readonly class RefusedExtensions
{
    /**
     * an extension that runs after a refused one: `extension`, the refused one
     */
    public const string RUNS_AFTER_REFUSED = Area::NAMESPACE_NAME
        . '/extension runs after a refused one';

    public function __construct(
        private Registry $registry,
        private Files $files,
        private Ownership $ownership,
        private Baselines $baselines,
        private Entries $entries,
    ) {}

    /**
     * the extensions as a migrate run would take them, nothing recorded:
     * a baseline that still stands in for the rows of its extension
     * is read in their place, and what it declares is checked as rows are.
     * each such baseline is read once, of a refused extension as well,
     * and handed on with the extensions
     *
     * @param list<ExtensionId>|null $extensions the extensions selected,
     *                                           null for every one
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function among(?array $extensions): SelectedExtensions
    {
        $onDisk = Scan::of($this->registry, $this->files, $extensions);

        return $this->read(
            $onDisk,
            $this->baselines->pendingOf($onDisk->registered),
            null,
        );
    }

    /**
     * the extensions the code of a site registers,
     * as a migrate run there would take them, nothing recorded:
     * the rule of `among()` over extensions read elsewhere
     * than the registry of the process.
     * the result for an extension depends
     * on it and on those it runs after alone:
     * a part that holds, with each extension, those it runs after
     * gives each the result the whole would
     *
     * @param list<Extension> $extensions
     * @param array<string, PendingBaseline> $baselines by extension id,
     *                                                  what the baseline
     *                                                  of each gave;
     *                                                  what the ledger recorded
     *                                                  since is passed over
     * @param SiteId $registeringSite the site whose code registers them
     *
     * @throws InvalidExtensionException when the extensions run
     *                                   after each other in a cycle
     * @throws DatabaseException
     */
    public function amongRecorded(
        array $extensions,
        array $baselines,
        SiteId $registeringSite,
    ): SelectedExtensions {
        $byId = [];

        foreach ($extensions as $extension) {
            $byId[$extension->id->value] = $extension;
        }

        $onDisk   = Scan::ofExtensions(RunOrder::of($byId), $this->files);
        $standing = [];

        foreach ($onDisk->registered as $id => $extension) {
            $baseline = isset($baselines[$id])
                ? $this->baselines->standing($extension->id, $baselines[$id])
                : null;

            if (null !== $baseline) {
                $standing[$id] = $baseline;
            }
        }

        return $this->read($onDisk, $standing, $registeringSite);
    }

    /**
     * the extensions as a migrate run takes them, after recording the owner
     * of each that has none and each baseline not recorded yet;
     * call it under the lock of the network
     *
     * @param list<ExtensionId>|null $extensions the extensions selected,
     *                                           null for every one
     * @param LockWait $wait how long to wait for the lock of the installation,
     *                       which a baseline may need (`Baselines::record()`)
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws LockHeldException when another network holds the lock
     *                           of the installation past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function claim(
        ?array $extensions,
        LockWait $wait,
    ): SelectedExtensions {
        $onDisk  = Scan::of($this->registry, $this->files, $extensions);
        $reasons = self::reasons($onDisk->refusals);
        $reasons += self::reasons(
            $this->ownership->claim($onDisk->extensions()),
        );

        foreach ($onDisk->availableMigrations as $id => $migrations) {
            if (isset($reasons[$id])) {
                continue;
            }

            try {
                $this->baselines->record($migrations, $wait);
            } catch (InvalidExtensionException $exception) {
                $reasons[$id] = $exception->reason;
            }
        }

        return $this->selected($onDisk, $reasons, [], []);
    }

    /**
     * @param array<string, PendingBaseline> $baselines by extension id,
     *                                                  what the baseline
     *                                                  of each gives
     *                                                  while it stands
     *                                                  in for its rows
     * @param SiteId|null $registeringSite the site whose code registers
     *                                     the extensions, null for the site
     *                                     of the process
     *
     * @throws DatabaseException
     */
    private function read(
        Scan $onDisk,
        array $baselines,
        ?SiteId $registeringSite,
    ): SelectedExtensions {
        $reasons = self::reasons($onDisk->refusals);
        $reasons += self::reasons(
            $this->ownership->refusals($onDisk->extensions(), $registeringSite),
        );
        $declared = [];

        foreach ($onDisk->availableMigrations as $id => $migrations) {
            if (isset($reasons[$id]) || ! isset($baselines[$id])) {
                continue;
            }

            try {
                $declared[$id] = $this->baselines->entriesOf(
                    $migrations,
                    $baselines[$id],
                );
            } catch (InvalidExtensionException $exception) {
                $reasons[$id] = $exception->reason;
            }
        }

        return $this->selected($onDisk, $reasons, $declared, $baselines);
    }

    /**
     * @param array<string, Reason> $reasons by extension id, why the files,
     *                                       the owner or the baseline
     *                                       of each refuse it
     * @param array<
     *     string,
     *     array<string, array<string, Entry>>,
     * > $declared by extension id, the entries of each baseline not recorded
     * @param array<string, PendingBaseline> $baselines by extension id
     *
     * @throws DatabaseException
     */
    private function selected(
        Scan $onDisk,
        array $reasons,
        array $declared,
        array $baselines,
    ): SelectedExtensions {
        $listed  = array_diff_key($onDisk->availableMigrations, $reasons);
        $refused = [];

        foreach ($reasons as $id => $reason) {
            $refused[$id] = new RefusedExtension(
                $onDisk->registered[$id],
                $reason,
            );
        }

        foreach ($this->invalidities($listed, $declared) as $id => $reason) {
            $refused[$id] ??= new RefusedExtension(
                $listed[$id]->extension,
                $reason,
                $listed[$id],
            );
        }

        // the extensions come in run order, so an extension refused here
        // refuses in its turn those that run after it
        foreach ($listed as $id => $migrations) {
            $other = self::refusedBefore($migrations, $refused);

            if (null !== $other && ! isset($refused[$id])) {
                $refused[$id] = new RefusedExtension(
                    $migrations->extension,
                    new Reason(
                        self::RUNS_AFTER_REFUSED,
                        ['extension' => $other->value],
                    ),
                    $migrations,
                );
            }
        }

        return new SelectedExtensions(
            $listed,
            $refused,
            $declared,
            $onDisk->registered,
            $baselines,
        );
    }

    /**
     * why an applied migration of each extension is invalid, the first
     * of its rows and, after them, of what its baseline declares. a checksum
     * that another network alone froze refuses nothing here: the migration
     * was applied to nothing a run of this one changes
     *
     * @param array<string, AvailableMigrations> $listed
     * @param array<
     *     string,
     *     array<string, array<string, Entry>>,
     * > $declared by extension id
     *
     * @return array<string, Reason> by extension id, those that have one
     *
     * @throws DatabaseException
     */
    private function invalidities(array $listed, array $declared): array
    {
        $reasons = [];
        $rows    = $this->entries->frozenEntries(self::extensionIds($listed));

        foreach ($rows as $row) {
            $id     = $row->id->migrationId->extensionId->value;
            $reason = isset($reasons[$id])
                ? null
                : self::invalidity($row, $listed);

            if (
                null !== $reason
                && null !== $this->entries->frozenAlike($row)
            ) {
                $reasons[$id] = $reason;
            }
        }

        foreach (self::frozenAmong($declared) as $entry) {
            $id     = $entry->id->migrationId->extensionId->value;
            $reason = self::invalidity($entry, $listed);

            if (null !== $reason) {
                $reasons[$id] ??= $reason;
            }
        }

        return $reasons;
    }

    /**
     * @param array<string, AvailableMigrations> $listed
     */
    private static function invalidity(Entry $entry, array $listed): ?Reason
    {
        $migrationId = $entry->id->migrationId;
        $migrations  = $listed[$migrationId->extensionId->value];

        return StatusEntry::of(
            $entry->id,
            $migrations->file($migrationId->migrationName),
            $entry,
        )->validationError();
    }

    /**
     * the first refused extension that the one of the migrations runs after
     *
     * @param array<string, RefusedExtension> $refused by extension id
     */
    private static function refusedBefore(
        AvailableMigrations $migrations,
        array $refused,
    ): ?ExtensionId {
        return array_find(
            $migrations->extension->after,
            static fn(ExtensionId $other): bool
                => isset($refused[$other->value]),
        );
    }

    /**
     * an entry of each migration and checksum the baselines declare,
     * those of an extension by migration name,
     * as `Entries::frozenEntries()` gives the rows recorded:
     * the first invalid one is the reason, so a read names
     * the migration a run names once it has recorded the baseline
     *
     * @param array<
     *     string,
     *     array<string, array<string, Entry>>,
     * > $declared by extension id
     *
     * @return list<Entry>
     */
    private static function frozenAmong(array $declared): array
    {
        $frozen = [];

        foreach ($declared as $id => $byTarget) {
            $entries = array_merge(
                ...array_map(array_values(...), array_values($byTarget)),
            );

            usort($entries, self::byMigrationName(...));

            foreach ($entries as $entry) {
                $key = implode(
                    ' ',
                    [
                        $id,
                        $entry->id->migrationId->migrationName->value,
                        $entry->checksum->value ?? '',
                    ],
                );

                $frozen[$key] ??= $entry;
            }
        }

        return array_values($frozen);
    }

    /**
     * the order of the bytes of the names,
     * which is the order of the column that holds them
     */
    private static function byMigrationName(Entry $one, Entry $other): int
    {
        return strcmp(
            $one->id->migrationId->migrationName->value,
            $other->id->migrationId->migrationName->value,
        );
    }

    /**
     * @param array<string, Refusal> $refusals by extension id
     *
     * @return array<string, Reason> by extension id
     */
    private static function reasons(array $refusals): array
    {
        return array_map(
            static fn(Refusal $refusal): Reason => $refusal->reason,
            $refusals,
        );
    }

    /**
     * @param array<string, AvailableMigrations> $availableMigrations
     *
     * @return list<ExtensionId>
     */
    private static function extensionIds(array $availableMigrations): array
    {
        return array_map(
            static fn(AvailableMigrations $migrations): ExtensionId
                => $migrations->extension->id,
            array_values($availableMigrations),
        );
    }
}
