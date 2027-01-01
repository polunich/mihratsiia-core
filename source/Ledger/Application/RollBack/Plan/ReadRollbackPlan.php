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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan;

use Polunich\Mihratsiia\Core\Ledger\Application\AskSite;
use Polunich\Mihratsiia\Core\Ledger\Domain\Entries\Entry;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlanCall;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Runs;
use Polunich\Mihratsiia\Core\Ledger\Domain\Selection\Selection;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;

/**
 * reads what a rollback on a site would undo, as a process of the site
 * tells it (`PlanRollback`)
 *
 * @internal
 */
final readonly class ReadRollbackPlan
{
    public function __construct(
        private AskSite $askSite,
        private PlanRollback $planRollback,
        private ReadUndoneEntries $readUndoneEntries,
        private Runs $runs,
        private Networks $networks,
    ) {}

    /**
     * the plan of the latest migrate run that applied a versioned migration
     * of an extension the site registers
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    public function ofSite(SiteId $siteId): RollbackPlan
    {
        return $this->askSite->named($siteId, new RollbackPlanCall(null));
    }

    /**
     * the plan on the site the run changed, or, where it changed none,
     * on the one whose process executed it: the process that creates a site
     * is of another. where the network has the site no more,
     * this process tells the plan, as any process refuses
     * what was applied to a site that is gone
     *
     * @throws InvalidExtensionException
     * @throws DatabaseException
     * @throws ListenerFailedException
     * @throws UnreachedException
     */
    public function ofRun(RunId $runId): RollbackPlan
    {
        $siteId = $this->changedSiteId($runId)
            ?? $this->runs->find($runId)?->siteId;

        if (null === $siteId || ! $this->networks->servesNetworkOf($siteId)) {
            return ($this->planRollback)($runId);
        }

        return ($this->askSite)($siteId, new RollbackPlanCall($runId));
    }

    /**
     * the site that holds a row of the run, null where none does:
     * one run changes one site at most
     *
     * @throws DatabaseException
     */
    private function changedSiteId(RunId $runId): ?SiteId
    {
        $changed = array_find(
            ($this->readUndoneEntries)($runId, Selection::everything()),
            static fn(Entry $entry): bool => $entry->id->target->isSite(),
        );

        return $changed?->id->target->siteId;
    }
}
