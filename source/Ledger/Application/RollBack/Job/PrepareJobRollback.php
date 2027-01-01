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

namespace Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job;

use Polunich\Mihratsiia\Core\Job\Domain\Jobs;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\AppliedPart;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackJobParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\RollBackNetworkParameters;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * prepares the next job of the rollback of a whole job from what is left of it:
 * first one over the sites, then one for the targets above them,
 * which the migrations of the sites may build on, and none once nothing
 * is left. so a caller asks for the next job after each until there is none.
 * the plan of all that is left is read before each,
 * and a refusal in it, or a site that does not tell its part, refuses the job:
 * no part is undone of what cannot be undone whole
 *
 * @internal
 */
final readonly class PrepareJobRollback
{
    public function __construct(
        private FindAppliedParts $findAppliedParts,
        private ReadJobRollbackPlan $readPlan,
        private Jobs $jobs,
        private Networks $networks,
        private Sites $sites,
    ) {}

    /**
     * @param JobId $undoneJobId the job to undo
     * @param Limits $limits those of each call of a site
     *
     * @throws JobRollbackRefusedException when the job did not end,
     *                                     or the plan of what is left of it
     *                                     is refused
     * @throws DatabaseException
     */
    public function __invoke(
        JobId $undoneJobId,
        Limits $limits,
    ): RollBackJobParameters|RollBackNetworkParameters|null {
        $parts = ($this->findAppliedParts)($undoneJobId);

        if ([] === $parts) {
            return null;
        }

        $plan = $this->readPlan->ofParts($undoneJobId, $parts);

        if ($plan->isRefused()) {
            throw JobRollbackRefusedException::heldBack($undoneJobId, $plan);
        }

        $siteIds = self::changedSiteIds($parts);

        if ([] !== $siteIds) {
            return $this->overSites($undoneJobId, $siteIds, $limits);
        }

        return new RollBackNetworkParameters(
            $undoneJobId,
            $parts[0]->siteId($this->networks) ?? $this->sites->servedId(),
            $limits,
        );
    }

    /**
     * @param list<AppliedPart> $parts
     *
     * @return list<int> each once, in the order of the parts
     */
    private static function changedSiteIds(array $parts): array
    {
        $siteIds = [];

        foreach ($parts as $part) {
            if (null !== $part->changedSiteId) {
                $siteIds[$part->changedSiteId->value] = true;
            }
        }

        return array_keys($siteIds);
    }

    /**
     * the rollback over as many of the sites as a job keeps in its parameters,
     * which name each by its id; the sites past them are those of the next job
     *
     * @param non-empty-list<int> $siteIds
     */
    private function overSites(
        JobId $undoneJobId,
        array $siteIds,
        Limits $limits,
    ): RollBackJobParameters {
        $keptCount    = 1;
        $tooManyCount = count($siteIds) + 1;

        // a job keeps one site at the least; each step halves the counts
        // between one that it keeps and one that it does not
        while ($tooManyCount - $keptCount > 1) {
            $count = intdiv($keptCount + $tooManyCount, 2);

            $ofFirst = self::ofSites(
                $undoneJobId,
                array_slice($siteIds, 0, $count),
                $limits,
            );

            if ($this->jobs->canKeep($ofFirst)) {
                $keptCount = $count;
            } else {
                $tooManyCount = $count;
            }
        }

        return self::ofSites(
            $undoneJobId,
            array_slice($siteIds, 0, $keptCount),
            $limits,
        );
    }

    /**
     * @param list<int> $siteIds
     */
    private static function ofSites(
        JobId $undoneJobId,
        array $siteIds,
        Limits $limits,
    ): RollBackJobParameters {
        return new RollBackJobParameters(
            $undoneJobId,
            Filter::oneOf(SiteFields::id(), $siteIds),
            $limits,
        );
    }
}
