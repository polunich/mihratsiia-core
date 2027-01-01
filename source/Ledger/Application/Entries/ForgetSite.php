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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Entries;

use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Skips\Skips;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\Lock;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * drops the rows and the skips the ledger keeps of a deleted site;
 * its history stays.
 * a process may delete a site of another network than its own,
 * so the lock it takes is that of the network of the site.
 * where another run holds that lock past the wait,
 * the rows stay until the next repair drops them
 *
 * @internal
 */
final readonly class ForgetSite
{
    public function __construct(
        private Entries $entries,
        private Skips $skips,
        private Networks $networks,
        private Lock $lock,
    ) {}

    /**
     * @throws LockHeldException when another run holds the lock past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public function __invoke(SiteId $siteId, Limits $limits): void
    {
        // the rows of a site no network has are the main one's
        $networkId = $this->networks->ofSite($siteId)
            ?? $this->networks->mainId();

        $this->lock
            ->forNetwork($networkId)
            ->take($limits->lockWaitSeconds)
            ->run(fn() => $this->forget(Target::site($siteId)));
    }

    /**
     * @throws DatabaseException
     */
    private function forget(Target $site): void
    {
        $this->entries->removeTarget($site);
        $this->skips->removeTarget($site);
    }
}
