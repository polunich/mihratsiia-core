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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Migrate;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\WalkedRun;
use Polunich\Mihratsiia\Core\Ledger\Application\Skips\IsApplicable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Time\Deadline;

/**
 * a migrate run that applies what its walk takes, until its time is over
 *
 * @internal
 */
final readonly class AppliedRun implements WalkedRun
{
    /**
     * @param array<string, Extension> $registered by extension id
     */
    public function __construct(
        private ApplyMigration $applyMigration,
        private RecordRemovals $recordRemovals,
        private IsApplicable $isApplicable,
        private KnownRows $rows,
        private MigrateReportBuilder $builder,
        private Deadline $deadline,
        private array $registered,
    ) {}

    /**
     * records the removed migrations of the extension:
     * once a migration of it is applied,
     * a target that came to the extension without them
     * would look like one that jumped over them
     */
    #[Override]
    public function begin(Extension $extension, Target $target): void
    {
        ($this->recordRemovals)(
            $extension,
            $target,
            $this->rows->of($extension->id, $target),
            $this->builder,
        );
    }

    /**
     * past the time limit it starts none: the migrate run is not complete,
     * and a batched migration the limit stopped between its steps is paused
     */
    #[Override]
    public function take(MigrationFile $file, Target $target): ?Result
    {
        if ($this->deadline->hasPassed()) {
            $this->builder->markIncomplete();

            return null;
        }

        $outcome = ($this->applyMigration)(
            $this->registered[$file->extensionId->value],
            $file,
            $target,
            $this->rows->row(new EntryId($file->id(), $target)),
            $this->builder->runId,
            $this->deadline,
        );

        $this->builder->add($outcome);

        if (Result::Paused === $outcome->result) {
            $this->builder->markIncomplete();
        }

        return $outcome->result;
    }

    #[Override]
    public function hasUnmetCondition(MigrationFile $file, Target $target): bool
    {
        return ! ($this->isApplicable)(
            $file,
            $target,
            $this->rows->row(new EntryId($file->id(), $target)),
        );
    }
}
