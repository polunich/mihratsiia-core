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

use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\KnownRows;
use Polunich\Mihratsiia\Core\Ledger\Application\Dependencies\WalkedRun;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationFile;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * a migrate run supposed and not made: each migration its walk takes
 * is applied or, its condition not holding now, skipped
 *
 * @internal
 */
final class SupposedRun implements WalkedRun
{
    /**
     * @var array<string, StatusEntry> by the key of the row
     *                                 (`EntryId::key()`),
     *                                 the condition asked
     */
    private array $statuses = [];

    /**
     * @var list<StatusEntry>
     */
    private array $taken = [];

    /**
     * @param array<string, Extension> $registered by extension id
     */
    public function __construct(
        private readonly ReadTargetStatus $readTargetStatus,
        private readonly KnownRows $rows,
        private readonly array $registered,
    ) {}

    /**
     * takes in where a migration stands as it was read already,
     * so its condition is asked once
     */
    public function know(StatusEntry $status): void
    {
        $this->statuses[$status->id->key()] = $status;
    }

    /**
     * what the run took on the targets, in its order
     *
     * @param list<Target> $targets
     *
     * @return list<StatusEntry>
     */
    public function takenOn(array $targets): array
    {
        $covered = [];

        foreach ($targets as $target) {
            $covered[$target->key()] = true;
        }

        return array_values(array_filter(
            $this->taken,
            static fn(StatusEntry $entry): bool
                => isset($covered[$entry->id->target->key()]),
        ));
    }

    #[Override]
    public function begin(Extension $extension, Target $target): void {}

    #[Override]
    public function take(MigrationFile $file, Target $target): Result
    {
        $status = $this->status($file, $target);

        $this->taken[] = $status;

        return $status->hasUnmetCondition ? Result::Skipped : Result::Applied;
    }

    #[Override]
    public function hasUnmetCondition(MigrationFile $file, Target $target): bool
    {
        return $this->status($file, $target)->hasUnmetCondition;
    }

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    private function status(MigrationFile $file, Target $target): StatusEntry
    {
        $id = new EntryId($file->id(), $target);

        return $this->statuses[$id->key()]
            ??= $this->readTargetStatus->withCondition(
                $this->rows->status($file, $target),
                $this->rows->row($id),
                $this->registered[$file->extensionId->value],
                $file,
            );
    }
}
