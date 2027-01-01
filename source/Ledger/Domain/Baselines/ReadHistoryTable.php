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

use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryRow;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTables;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * @internal reads what a history table tells of an extension,
 *           as the entries of a baseline. a row counts where it names
 *           a migration of the kind of the table that the extension ships
 *           or declares removed: one removed that its runner applied
 *           is marked deleted, and would be taken for jumped over
 *           without its entry. a name is compared as text,
 *           before it is held to the rule of a migration name:
 *           a row of another plugin may break that rule.
 *           a table has no key on the name, so it may name a migration
 *           twice: the rows of one migration on one target give one entry,
 *           with the earliest time they tell
 */
final readonly class ReadHistoryTable
{
    public function __construct(
        private HistoryTables $tables,
        private Files $files,
        private Networks $networks,
    ) {}

    /**
     * what the table tells of the targets above the sites, or,
     * where each site has a table of its own, of the site:
     * one table, read in one statement
     *
     * @return list<BaselineEntry> one for each migration and target
     *
     * @throws InvalidExtensionException when the directory of the extension
     *                                   for the kind of the table
     *                                   cannot be read
     * @throws InvalidArgumentException when a row names a file
     *                                  of the extension whose name breaks
     *                                  the rule of a migration name
     * @throws DatabaseException
     */
    public function __invoke(
        Extension $extension,
        HistoryTable $table,
        SiteId $siteId,
    ): array {
        $names = $this->names($extension, $table->targetKind);

        return $this->entries(
            $table,
            $names,
            $this->tables->rows($table, self::asked($names), $siteId),
        );
    }

    /**
     * what the table tells of the whole network, a part at a time,
     * read as the parts are walked: where each site has a table of its own,
     * the entries of a large network are never held together.
     * the entries of one target come in one part
     *
     * @return iterable<list<BaselineEntry>> the parts, to be walked once
     *
     * @throws InvalidExtensionException as `__invoke()` throws it,
     *                                   and as the parts are walked
     * @throws InvalidArgumentException likewise
     * @throws DatabaseException likewise
     */
    public function ofNetwork(
        Extension $extension,
        HistoryTable $table,
    ): iterable {
        $names = $this->names($extension, $table->targetKind);
        $parts = $this->tables->rowsOfNetwork($table, self::asked($names));

        foreach ($parts as $rows) {
            yield $this->entries($table, $names, $rows);
        }
    }

    /**
     * @param array<string, true> $names by name, the migrations that count
     * @param list<HistoryRow> $rows
     *
     * @return list<BaselineEntry>
     */
    private function entries(
        HistoryTable $table,
        array $names,
        array $rows,
    ): array {
        $rowByKey   = [];
        $timesByKey = [];

        foreach ($rows as $row) {
            if (! isset($names[$row->name])) {
                continue;
            }

            $key = $row->siteId?->value . ' ' . $row->name;

            $rowByKey[$key] = $row;

            if (null !== $row->time) {
                $timesByKey[$key][] = $row->time;
            }
        }

        $entries = [];

        foreach ($rowByKey as $key => $row) {
            $times = $timesByKey[$key] ?? [];

            $entries[] = new BaselineEntry(
                $row->name,
                $this->target($table->targetKind, $row),
                applicationTime: [] === $times ? null : min($times),
            );
        }

        return $entries;
    }

    /**
     * the names as the database is asked for them:
     * PHP keeps a name of digits alone as an integer key
     *
     * @param array<string, true> $names
     *
     * @return list<string>
     */
    private static function asked(array $names): array
    {
        return array_map(strval(...), array_keys($names));
    }

    /**
     * the names of the migrations of the kind the extension ships
     * or declares removed
     *
     * @return array<string, true> by name
     *
     * @throws InvalidExtensionException
     */
    private function names(Extension $extension, TargetKind $targetKind): array
    {
        $names = array_fill_keys(
            array_keys(
                $extension->declarations->removed->versions($targetKind),
            ),
            true,
        );

        $directory = $extension->directory($targetKind);

        if (null === $directory) {
            return $names;
        }

        $paths = $this->files->inDirectory($directory);

        if (null === $paths) {
            throw InvalidExtensionException::unreadableDirectory(
                $extension->id,
                $directory,
            );
        }

        foreach (array_filter($paths, MigrationFile::isAt(...)) as $path) {
            $names[basename($path, MigrationFile::EXTENSION)] = true;
        }

        return $names;
    }

    private function target(TargetKind $targetKind, HistoryRow $row): Target
    {
        if (TargetKind::Site !== $targetKind) {
            return TargetKind::Network === $targetKind
                ? Target::network($this->networks->servedId())
                : Target::installation();
        }

        if (null === $row->siteId) {
            throw new LogicException(
                'a row of the history table of a site names no site',
            );
        }

        return Target::site($row->siteId);
    }
}
