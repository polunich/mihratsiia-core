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

use Generator;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\IsApplicable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\ServedSites;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * where each migration of some extensions stands on one target,
 * from its file, its row and, where a migrate run would reach it,
 * its condition (`Conditional`).
 * a process that runs the code of the extension for the target asks
 * the condition as that run would; any other takes the answer
 * that the last run to ask it there kept (`Skips`).
 * no file of a migration that a run would not reach is loaded
 *
 * @internal
 */
final readonly class ReadTargetStatus
{
    public function __construct(
        private Registry $registry,
        private IsApplicable $isApplicable,
        private Skips $skips,
        private Sites $sites,
    ) {}

    /**
     * read as they are walked, so a caller that stops at one
     * asks no condition after it
     *
     * @param array<string, array<string, Entry>> $rows the rows
     *                                                  of the extensions
     *                                                  on the target,
     *                                                  by extension id,
     *                                                  then by migration name
     *
     * @return Generator<int, StatusEntry> of each extension in the order given,
     *                                     its files in name order,
     *                                     then each row whose file is gone
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(
        Target $target,
        AvailableExtensions $extensions,
        array $rows,
    ): Generator {
        $unasked = [];

        foreach ($extensions as $id => $migrations) {
            if (! $this->runsCodeOf($migrations->extension, $target)) {
                $unasked[$id] = $migrations->extension->id;
            }
        }

        $skips = $this->skips->at($target, array_values($unasked));

        foreach ($extensions as $id => $migrations) {
            $declarations    = $migrations->extension->declarations;
            $rowsOfExtension = $rows[$id] ?? [];
            $skipped         = isset($unasked[$id]) ? $skips[$id] ?? [] : null;

            foreach ($migrations->files($target->kind()) as $file) {
                $row = $rowsOfExtension[$file->name->value] ?? null;

                yield $this->asked(
                    StatusEntry::of(
                        new EntryId($file->id(), $target),
                        $file,
                        $row,
                    )->withAutomatic(
                        isAutomatic: $declarations->appliesAutomatically($file->name),
                    ),
                    $row,
                    $file,
                    $skipped,
                );
            }

            foreach ($rowsOfExtension as $row) {
                $name = $row->id->migrationId->migrationName;

                if (null === $migrations->file($name)) {
                    yield StatusEntry::of(
                        $row->id,
                        null,
                        $row,
                        $declarations->removed->version(
                            $target->kind(),
                            $name,
                        ),
                    )->withAutomatic(
                        isAutomatic: $declarations->appliesAutomatically($name),
                    );
                }
            }
        }
    }

    /**
     * the status with what the declarations of the extension
     * and the condition of the migration add to it
     *
     * @param StatusEntry $status where it stands by its file and its row
     * @param Entry|null $row null for none
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function withCondition(
        StatusEntry $status,
        ?Entry $row,
        Extension $extension,
        MigrationFile $file,
    ): StatusEntry {
        $target  = $status->id->target;
        $id      = $extension->id;
        $skipped = $this->runsCodeOf($extension, $target)
            ? null
            : $this->skips->at($target, [$id])[$id->value] ?? [];

        return $this->asked(
            $status->withAutomatic(
                isAutomatic: $extension->declarations->appliesAutomatically($file->name),
            ),
            $row,
            $file,
            $skipped,
        );
    }

    /**
     * @param Entry|null $row null for none
     * @param array<string, true>|null $skipped the migrations
     *                                          of the extension
     *                                          the last run skipped there,
     *                                          by name;
     *                                          null where the condition
     *                                          is asked
     *
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    private function asked(
        StatusEntry $status,
        ?Entry $row,
        MigrationFile $file,
        ?array $skipped,
    ): StatusEntry {
        if (! $status->isConsidered()) {
            return $status;
        }

        $isSkipped = null === $skipped
            ? ! ($this->isApplicable)($file, $status->id->target, $row)
            : isset($skipped[$file->name->value]);

        return $isSkipped ? $status->skipped() : $status;
    }

    /**
     * whether a migrate run of this process would call the migrations
     * of the extension on the target: its code registers the extension
     * with the same directory, and it serves the target,
     * as every process does the installation and the network
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function runsCodeOf(Extension $extension, Target $target): bool
    {
        $registered = $this->registry->find($extension->id);
        $kind       = $target->kind();

        return null !== $registered
            && $registered->directory($kind) === $extension->directory($kind)
            && (
                ! $target->isSite()
                    || ServedSites::serves($this->sites, $target->siteId)
            );
    }
}
