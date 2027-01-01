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

use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\Baselines;
use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\PendingBaseline;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\DeclaredEntries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Dependencies\DependencyGraph;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\RunOrder;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Scan;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockWait;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the one rule by which a migrate run refuses an extension,
 * asked by the run and by every read that tells what a run would do.
 * an extension is refused where its files cannot be read or are misnamed,
 * its code is not installed or its id is the ledger's
 * for other code (`Ownership`), its baseline cannot be read,
 * a migration it applied or paused on the installation,
 * on the network or on any site of it is invalid (`StatusEntry::isInvalid()`),
 * the installation or the network jumped over a migration
 * it removed since (`UnappliedRemovals`),
 * or it runs after a refused one, directly or through another.
 * a site that jumped over one refuses the extension
 * on that site alone (`onSite()`).
 * of a history table each site has, not recorded yet, a read takes
 * the table of the site of its process alone, where the run reads
 * that of every site (`Baselines`)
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
        private UnappliedRemovals $unappliedRemovals,
        private Networks $networks,
    ) {}

    /**
     * the extensions as a migrate run would take them, nothing recorded:
     * a baseline that still stands in for the rows of its extension
     * is read in their place, and what it declares is checked as rows are.
     * each such baseline is read once, of a refused extension as well,
     * and handed on with the extensions.
     * those the migrations of a selected one wait for come with it
     * (`SelectedExtensions::$linked`)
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
        $dependencies = $this->registeredDependencies();
        $onDisk       = $this->scan($extensions, $dependencies);
        $selected     = $this->read(
            $onDisk,
            $this->baselines->pendingOf($onDisk->registered),
            null,
            $dependencies,
        );

        return null === $extensions ? $selected : $selected->only($extensions);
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

        return $this->read(
            $onDisk,
            $standing,
            $registeringSite,
            self::dependenciesAmong($extensions),
        );
    }

    /**
     * the extensions as a migrate run takes them, after recording the owner
     * of each that has none and each baseline not recorded yet,
     * of those `among()` adds to the selected ones as well;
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
        $dependencies = $this->registeredDependencies();
        $onDisk       = $this->scan($extensions, $dependencies);

        $reasons = self::reasons($onDisk->refusals);
        $reasons += self::reasons(
            $this->ownership->claim($onDisk->available->extensions()),
        );

        foreach ($onDisk->available as $id => $migrations) {
            if (isset($reasons[$id])) {
                continue;
            }

            try {
                $this->baselines->record($migrations, $wait);
            } catch (InvalidExtensionException $exception) {
                $reasons[$id] = $exception->reason;
            }
        }

        $selected = $this->selected($onDisk, $reasons, [], [], $dependencies);

        return null === $extensions ? $selected : $selected->only($extensions);
    }

    /**
     * the extensions refused on one site alone: each that jumped there
     * over a migration it removed since, and those that run after it
     *
     * @param AvailableExtensions $runnable those active on the site
     *                                      that nothing else refuses
     * @param array<string, array<string, Entry>> $rows the rows on the site,
     *                                                  by extension id,
     *                                                  then by migration name
     *
     * @return array<string, RefusedExtension> by extension id, in run order
     *
     * @throws DatabaseException
     */
    public function ofSite(
        SiteId $siteId,
        AvailableExtensions $runnable,
        array $rows,
    ): array {
        $refused = $this->jumping(Target::site($siteId), $runnable, $rows);

        return $refused + self::followers($runnable, $refused);
    }

    /**
     * the extensions selected as they are on disk,
     * with those that their migrations wait for
     *
     * @param list<ExtensionId>|null $extensions null for every one
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function scan(
        ?array $extensions,
        DependencyGraph $dependencies,
    ): Scan {
        return Scan::of(
            $this->registry,
            $this->files,
            null === $extensions
                ? null
                : [...$extensions, ...$dependencies->neededBy($extensions)],
        );
    }

    /**
     * the dependencies every extension of the process declares:
     * one may ask a migration of a selected extension to wait
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function registeredDependencies(): DependencyGraph
    {
        return self::dependenciesAmong($this->registry->extensions());
    }

    /**
     * @param list<Extension> $extensions
     */
    private static function dependenciesAmong(array $extensions): DependencyGraph
    {
        return DependencyGraph::of(
            array_map(
                static fn(Extension $extension): array
                    => [$extension->id, $extension->declarations],
                $extensions,
            ),
        );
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
        DependencyGraph $dependencies,
    ): SelectedExtensions {
        $reasons = self::reasons($onDisk->refusals);
        $reasons += self::reasons(
            $this->ownership->refusals($onDisk->available->extensions(), $registeringSite),
        );
        $declared = [];

        foreach ($onDisk->available as $id => $migrations) {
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

        return $this->selected(
            $onDisk,
            $reasons,
            $declared,
            $baselines,
            $dependencies,
        );
    }

    /**
     * @param array<string, Reason> $reasons by extension id, why the files,
     *                                       the owner or the baseline
     *                                       of each refuse it
     * @param array<string, DeclaredEntries> $declared by extension id,
     *                                                 the entries
     *                                                 of each baseline
     *                                                 not recorded
     * @param array<string, PendingBaseline> $baselines by extension id
     *
     * @throws DatabaseException
     */
    private function selected(
        Scan $onDisk,
        array $reasons,
        array $declared,
        array $baselines,
        DependencyGraph $dependencies,
    ): SelectedExtensions {
        $listed  = $onDisk->available->without($reasons);
        $refused = [];

        foreach ($reasons as $id => $reason) {
            $refused[$id] = new RefusedExtension(
                $onDisk->registered[$id],
                $reason,
            );
        }

        foreach ($this->invalidities($listed, $declared) as $id => $reason) {
            $refused[$id] ??= new RefusedExtension(
                $onDisk->registered[$id],
                $reason,
                $listed->migrationsOf($onDisk->registered[$id]->id),
            );
        }

        $rows = new RecordedRows($this->entries, $declared);

        foreach (Target::aboveSites($this->networks->servedId()) as $target) {
            $removing = $listed->removing($target->kind());

            $refused += $this->jumping(
                $target,
                $removing,
                $rows->at($target, $removing->ids()),
            );
        }

        return new SelectedExtensions(
            $listed,
            $refused + self::followers($listed, $refused),
            $declared,
            $onDisk->registered,
            $baselines,
            $dependencies,
        );
    }

    /**
     * the extensions that jumped on the target over a migration
     * they removed since
     *
     * @param array<string, array<string, Entry>> $rows the rows on the target,
     *                                                  by extension id,
     *                                                  then by migration name
     *
     * @return array<string, RefusedExtension> by extension id
     *
     * @throws DatabaseException
     */
    private function jumping(
        Target $target,
        AvailableExtensions $listed,
        array $rows,
    ): array {
        $refused = [];

        foreach ($listed as $id => $migrations) {
            $reason = $this->unappliedRemovals->reasonOn(
                $migrations->extension,
                $target,
                $rows[$id] ?? [],
            );

            if (null !== $reason) {
                $refused[$id] = new RefusedExtension(
                    $migrations->extension,
                    $reason,
                    $migrations,
                    $target->kind(),
                );
            }
        }

        return $refused;
    }

    /**
     * the extensions refused over the refused ones they run after.
     * the extensions come in run order, so one refused here
     * refuses in its turn those that run after it
     *
     * @param array<string, RefusedExtension> $refused by extension id
     *
     * @return array<string, RefusedExtension> by extension id, in run order
     */
    private static function followers(
        AvailableExtensions $listed,
        array $refused,
    ): array {
        $followers = [];

        foreach ($listed->without($refused) as $id => $migrations) {
            $other = self::refusedBefore(
                $migrations,
                $refused + $followers,
            );

            if (null !== $other) {
                $followers[$id] = new RefusedExtension(
                    $migrations->extension,
                    self::runsAfterRefused($other),
                    $migrations,
                );
            }
        }

        return $followers;
    }

    /**
     * why an extension that runs after the given one is held back with it
     */
    public static function runsAfterRefused(ExtensionId $before): Reason
    {
        return new Reason(
            self::RUNS_AFTER_REFUSED,
            ['extension' => $before->value],
        );
    }

    /**
     * why an applied migration of each extension is invalid, the first
     * of its rows and, after them, of what its baseline declares.
     * a checksum that another network alone froze refuses nothing here:
     * the migration was applied to nothing a run of this one changes
     *
     * @param array<string, DeclaredEntries> $declared by extension id
     *
     * @return array<string, Reason> by extension id, those that have one
     *
     * @throws DatabaseException
     */
    private function invalidities(
        AvailableExtensions $listed,
        array $declared,
    ): array {
        $reasons = [];
        $rows    = $this->entries->frozenEntries($listed->ids());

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
     * null for a migration its extension declares removed:
     * what became of it is asked of each target (`UnappliedRemovals`)
     */
    private static function invalidity(
        Entry $entry,
        AvailableExtensions $listed,
    ): ?Reason {
        $migrationId = $entry->id->migrationId;
        $migrations  = $listed->migrationsOf($migrationId->extensionId);
        $kind        = $entry->id->target->kind();

        $isRemoved = null !== $migrations?->extension->declarations->removed
            ->version($kind, $migrationId->migrationName);

        if (null === $migrations || $isRemoved) {
            return null;
        }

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
     * @param array<string, DeclaredEntries> $declared by extension id
     *
     * @return list<Entry>
     */
    private static function frozenAmong(array $declared): array
    {
        $frozen = [];

        foreach ($declared as $id => $ofBaseline) {
            $entries = $ofBaseline->all();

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
}
