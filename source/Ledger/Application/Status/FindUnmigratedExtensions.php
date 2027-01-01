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

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\RecordedRows;
use Polunich\Mihratsiia\Core\Ledger\Domain\Refusals\RefusedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\UnmigratedExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\AvailableExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * finds the extensions that have a migration outstanding
 * or that a migrate run would refuse, on the installation, on the network
 * or on one site, for work that writes to their tables.
 * it reads every extension of the process, since one builds on the others,
 * and hashes every applied file, a cost no ordinary request should pay.
 * the answer holds for as long as no migrate run goes on,
 * so work that builds on it asks under the lock of the network
 *
 * @internal
 */
final readonly class FindUnmigratedExtensions
{
    public function __construct(
        private RefusedExtensions $refusedExtensions,
        private Presences $presences,
        private Entries $entries,
        private ReadTargetStatus $readTargetStatus,
        private Networks $networks,
    ) {}

    /**
     * @param SiteId $siteId the site this process serves
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(SiteId $siteId): UnmigratedExtensions
    {
        $extensions  = $this->refusedExtensions->among(null);
        $rows        = new RecordedRows($this->entries, $extensions->declared);
        $widestKinds = array_fill_keys(
            array_keys($extensions->refused),
            TargetKind::Installation,
        );
        $targets = [
            ...Target::aboveSites($this->networks->servedId()),
            Target::site($siteId),
        ];

        foreach ($targets as $target) {
            $unmigrated = $this->unmigratedOn(
                $target,
                $extensions->listed->without($widestKinds),
                $rows,
            );

            $widestKinds += array_fill_keys($unmigrated, $target->kind());
        }

        return new UnmigratedExtensions(
            $widestKinds,
            $extensions->registered,
            $extensions->dependencies,
        );
    }

    /**
     * @return list<array-key> the ids of those not migrated on the target
     *
     * @throws DatabaseException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     */
    private function unmigratedOn(
        Target $target,
        AvailableExtensions $extensions,
        RecordedRows $rows,
    ): array {
        $active   = $extensions->activeOn($target, $this->presences);
        $recorded = $rows->at($target, $active->ids());
        $refused  = $target->isSite()
            ? $this->refusedExtensions->ofSite($target->siteId, $active, $recorded)
            : [];
        $statuses = ($this->readTargetStatus)($target, $active, $recorded);
        $ids      = $refused;

        foreach ($statuses as $status) {
            if ($status->isOutstanding()) {
                $ids[$status->id->migrationId->extensionId->value] = true;
            }
        }

        return array_keys($ids);
    }
}
