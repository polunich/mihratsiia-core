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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\IsApplicable;
use Polunich\Mihratsiia\Core\Ledger\Application\Walk\IsBatched;
use Polunich\Mihratsiia\Core\Ledger\Application\Walk\TakenMigrations;
use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\PendingBaseline;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\RunScope;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\SelectedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\RemovalsOnTarget;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * whether a migrate run would write anything of the installation,
 * so that it needs the lock every network shares:
 * it takes a migration there, or records one as removed,
 * as applied by a baseline, or what an applied one needs.
 * an extension that another one holds back counts too:
 * that it waits shows only as the run goes on
 *
 * @internal
 */
final readonly class ChangesInstallation
{
    public function __construct(
        private Entries $entries,
        private IsBatched $isBatched,
        private IsApplicable $isApplicable,
        private RecordDependencies $recordDependencies,
    ) {}

    /**
     * @param SelectedExtensions $extensions those the run selects,
     *                                       before or after it claimed them
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when a listener of an event throws
     */
    public function __invoke(
        SelectedExtensions $extensions,
        RunScope $scope,
    ): bool {
        if (self::recordsBaseline($extensions)) {
            return true;
        }

        $target    = Target::installation();
        $declaring = $extensions->runnable()->declaring($target->kind());
        $rows      = new KnownRows(new RecordedRows($this->entries));

        // read ahead: one query for all the extensions, not one for each
        $rows->at($target, $declaring->ids());

        $takenMigrations = new TakenMigrations(
            $scope,
            $rows,
            $this->isBatched,
            fn(MigrationFile $file, Target $target): bool
                => $this->hasUnmetCondition($file, $target, $rows),
        );

        foreach ($declaring as $migrations) {
            if (self::isChangedBy($migrations, $target, $rows, $takenMigrations)) {
                return true;
            }
        }

        return $this->recordDependencies->isOutstanding(
            $target,
            $declaring->ids(),
            $extensions->dependencies,
            $rows,
        );
    }

    /**
     * whether the run, as it claims the extensions, records a baseline
     * that declares a migration of the installation applied
     */
    private static function recordsBaseline(SelectedExtensions $extensions): bool
    {
        return array_any(
            array_diff_key($extensions->baselines, $extensions->refused),
            static fn(PendingBaseline $baseline): bool
                => $baseline->declaresInstallation(),
        );
    }

    /**
     * whether the run takes a migration of the extension on the target,
     * or records a removed one there. it takes them in order,
     * so it takes none where it stops before the first
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private static function isChangedBy(
        AvailableMigrations $migrations,
        Target $target,
        KnownRows $rows,
        TakenMigrations $takenMigrations,
    ): bool {
        $extension = $migrations->extension;
        $taken     = $takenMigrations->of(
            $extension,
            $rows->considered($migrations, $target),
            $target,
        );

        // the run records nothing of an extension it leaves to an operator
        if (null === $taken) {
            return false;
        }

        $removals = RemovalsOnTarget::of(
            $extension,
            $target,
            $rows->of($extension->id, $target),
        );

        if ($removals->isUnrecorded()) {
            return true;
        }

        return [] !== $taken
            && ! $takenMigrations->stopBefore($taken[0], $target);
    }

    /**
     * as `WalkedRun::hasUnmetCondition()` tells it, before the run
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function hasUnmetCondition(
        MigrationFile $file,
        Target $target,
        KnownRows $rows,
    ): bool {
        return ! ($this->isApplicable)(
            $file,
            $target,
            $rows->row(new EntryId($file->id(), $target)),
        );
    }
}
