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

use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\Baselines;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Ownership;
use Polunich\Mihratsiia\Core\Ledger\Domain\Removals\UnappliedRemovals;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableMigrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\InvalidMigrationFileException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * whether an extension still has migrations to apply on the installation,
 * on the network or on one site (`StatusEntry::isOutstanding()`),
 * or jumped there over one it removed since (`UnappliedRemovals`),
 * so its plugin can refuse work that needs schema it does not have yet.
 * a call lists the extension's directories, hashes its applied files
 * on the three targets and asks the conditions of those not applied
 * (`Conditional`), a cost to weigh before calling it on every request
 *
 * @internal
 */
final readonly class HasOutstandingMigrations
{
    public function __construct(
        private Registry $registry,
        private Files $files,
        private Presences $presences,
        private Entries $entries,
        private Baselines $baselines,
        private Ownership $ownership,
        private ReadTargetStatus $readTargetStatus,
        private UnappliedRemovals $unappliedRemovals,
        private Networks $networks,
    ) {}

    /**
     * @throws InvalidExtensionException when the code
     *                                   registers an extension wrongly,
     *                                   the extension is not registered,
     *                                   a directory of it
     *                                   or its baseline cannot be read,
     *                                   its code is not installed
     *                                   where wordpress loads it from,
     *                                   or code other than the owner the ledger
     *                                   keeps for its id registers it
     * @throws InvalidMigrationFileException when a file is misnamed,
     *                                       or a name is in two directories
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(ExtensionId $extensionId, SiteId $siteId): bool
    {
        $migrations = AvailableMigrations::of(
            $this->registry->extension($extensionId),
            $this->files,
        );
        $this->ownership->check($migrations->extension);

        $standIn = $this->baselines->declaredWhilePending(
            $migrations,
            $siteId,
        );
        $rows = new RecordedRows(
            $this->entries,
            null === $standIn ? [] : [$extensionId->value => $standIn],
        );

        $targets = [
            ...Target::aboveSites($this->networks->servedId()),
            Target::site($siteId),
        ];

        foreach ($targets as $target) {
            if (
                ! $migrations->extension->isActiveOn($target, $this->presences)
            ) {
                continue;
            }

            $recorded  = $rows->at($target, [$extensionId]);
            $unapplied = $this->unappliedRemovals->reasonOn(
                $migrations->extension,
                $target,
                $recorded[$extensionId->value] ?? [],
            );

            if (null !== $unapplied) {
                return true;
            }

            $statuses = ($this->readTargetStatus)(
                $target,
                AvailableExtensions::of([$migrations]),
                $recorded,
            );

            foreach ($statuses as $status) {
                if ($status->isOutstanding()) {
                    return true;
                }
            }
        }

        return false;
    }
}
