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

use Polunich\Mihratsiia\Core\Ledger\Application\Refusals\HeldBackKinds;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Status;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * where every selected migration stands,
 * and what a migrate run of the selection would refuse (`RefusedExtensions`).
 * read-only and lenient: it takes no lock,
 * creates no ledger and reports what it cannot read in place of failing,
 * so a fresh or a broken installation can still be looked at.
 * an extension refused over an applied migration,
 * or over one it runs after, keeps its migrations in the status;
 * a refusal that holds no migration of the selection back is not told.
 * it reads the sites this process serves (`ServedSites`),
 * the ones a migrate run of it would apply.
 * it hashes every applied file, a cost no ordinary request should pay
 *
 * @internal
 */
final readonly class ReadStatus
{
    public function __construct(
        private RefusedExtensions $refusedExtensions,
        private Presences $presences,
        private Entries $entries,
        private Sites $sites,
        private Networks $networks,
    ) {}

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(Selection $selection): Status
    {
        return $this->among(
            $selection,
            $this->refusedExtensions->among($selection->extensions),
        );
    }

    /**
     * the status of the selection among extensions read already,
     * so a caller that needs them for more reads the code and the files once
     *
     * @param SelectedExtensions $extensions the extensions of the selection,
     *                                       as `RefusedExtensions::among()`
     *                                       gives them
     *
     * @throws DatabaseException
     */
    public function among(
        Selection $selection,
        SelectedExtensions $extensions,
    ): Status {
        $rows     = new RecordedRows($this->entries, $extensions->declared);
        $heldBack = new HeldBackKinds($extensions, $this->presences);
        $served   = ServedSites::of($selection, $this->sites, $this->networks);
        $entries  = [];
        $targets  = [
            ...($selection->includesNetwork
                ? Target::aboveSites($this->networks->ownId())
                : []),
            ...array_map(Target::site(...), $served->siteIds),
        ];

        foreach ($targets as $target) {
            $recorded = $this->recordedAt($target, $extensions->listed, $rows);

            $heldBack->visit($target, $recorded);
            array_push(
                $entries,
                ...self::entriesAt($target, $extensions->listed, $recorded),
            );
        }

        return new Status(
            $entries,
            [...$heldBack->toldRefusals(), ...$served->refusals],
        );
    }

    /**
     * the rows on the target of the extensions active there
     *
     * @param array<string, AvailableMigrations> $availableMigrations
     *
     * @return array<string, array<string, Entry>> by the id of each extension
     *                                             active there, in run order,
     *                                             then by migration name
     *
     * @throws DatabaseException
     */
    private function recordedAt(
        Target $target,
        array $availableMigrations,
        RecordedRows $rows,
    ): array {
        $presences = $this->presences;
        $active    = array_filter(
            $availableMigrations,
            static fn(AvailableMigrations $migrations): bool
                => $migrations->extension->isActiveOn($target, $presences),
        );

        $recorded = $rows->at(
            $target,
            array_map(
                static fn(AvailableMigrations $migrations): ExtensionId
                    => $migrations->extension->id,
                array_values($active),
            ),
        );

        return array_replace(
            array_fill_keys(array_keys($active), []),
            $recorded,
        );
    }

    /**
     * the status of each migration of the extensions active on the target,
     * with each row of theirs whose file is gone
     *
     * @param array<string, AvailableMigrations> $availableMigrations
     * @param array<string, array<string, Entry>> $recorded as `recordedAt()`
     *                                                      gives the rows
     *
     * @return list<StatusEntry>
     */
    private static function entriesAt(
        Target $target,
        array $availableMigrations,
        array $recorded,
    ): array {
        $entries = [];

        foreach ($recorded as $id => $extensionRows) {
            $migrations = $availableMigrations[$id];

            foreach ($migrations->files($target->kind()) as $file) {
                $entries[] = StatusEntry::of(
                    new EntryId($file->id(), $target),
                    $file,
                    $extensionRows[$file->name->value] ?? null,
                );

                unset($extensionRows[$file->name->value]);
            }

            foreach ($extensionRows as $entry) {
                if (
                    null === $migrations->file(
                        $entry->id->migrationId->migrationName,
                    )
                ) {
                    $entries[] = StatusEntry::of($entry->id, null, $entry);
                }
            }
        }

        return $entries;
    }
}
