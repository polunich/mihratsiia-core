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

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\EntryId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * an extension a migrate run refuses, and why.
 * its migrations are known where its files, its owner and its baseline
 * could be read: it is refused over an applied migration that is invalid,
 * over a removed one that a target jumped over,
 * or over a refused extension it runs after,
 * and a status still lists what it brings
 *
 * @internal
 */
final readonly class RefusedExtension
{
    /**
     * @param AvailableMigrations|null $migrations null where they are not known
     * @param TargetKind|null $unappliedKind the kind of target that jumped over
     *                                       a removed migration
     *                                       (`UnappliedRemovals`),
     *                                       null where it is refused
     *                                       over anything else
     */
    public function __construct(
        public Extension $extension,
        public Reason $reason,
        public ?AvailableMigrations $migrations = null,
        private ?TargetKind $unappliedKind = null,
    ) {}

    /**
     * whether the refusal keeps a migrate run from a migration on the target:
     * the extension is active there,
     * and the run would consider a file of it (`StatusEntry::isConsidered()`),
     * the target jumped over a removed one or, its migrations not known,
     * it registers a directory of the target's kind
     *
     * @param array<string, Entry> $rows the rows of the extension
     *                                   on the target, by migration name
     */
    public function holdsBackOn(
        Target $target,
        Presences $presences,
        array $rows,
    ): bool {
        if (! $this->extension->isActiveOn($target, $presences)) {
            return false;
        }

        if ($target->kind() === $this->unappliedKind) {
            return true;
        }

        if (null === $this->migrations) {
            return null !== $this->extension->directory($target->kind());
        }

        foreach ($this->migrations->files($target->kind()) as $file) {
            $status = StatusEntry::of(
                new EntryId($file->id(), $target),
                $file,
                $rows[$file->name->value] ?? null,
            );

            if ($status->isConsidered()) {
                return true;
            }
        }

        return false;
    }

    /**
     * the refusal as a status or a run tells it
     *
     * @param list<TargetKind> $targetKinds the kinds of target it holds
     *                                      migrations back on
     */
    public function refusal(array $targetKinds): Refusal
    {
        return Refusal::ofExtension(
            $this->extension->id,
            $this->reason,
            $targetKinds,
        );
    }
}
