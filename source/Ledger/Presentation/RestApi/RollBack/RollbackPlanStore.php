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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\RestApi\RollBack;

use Closure;
use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Job\ReadJobRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Application\RollBack\Plan\ReadRollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\AppliedMigration;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException;
use Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Refusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\PairIdCodec;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Query\ParentScope;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * a list of the plan of a rollback, what it would undo or why it would refuse,
 * read below the migrate run it would undo, below a site,
 * of the latest migrate run there, or below a site of a job, of the runs
 * of that job there
 *
 * @internal
 *
 * @template T of AppliedMigration|Refusal
 *
 * @implements CollectionReader<NumberedRecord<T>>
 */
final readonly class RollbackPlanStore implements CollectionReader
{
    /**
     * @param Closure(): ReadRollbackPlan $readRollbackPlan
     * @param Closure(): ReadJobRollbackPlan $readJobRollbackPlan
     * @param Closure(RollbackPlan): list<T> $list
     */
    public function __construct(
        private Closure $readRollbackPlan,
        private Closure $readJobRollbackPlan,
        private Closure $list,
    ) {}

    /**
     * the site, the run or the site of the job is loaded before,
     * so its id is one
     *
     * @throws JobRollbackRefusedException when the job did not end
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     * @throws UnreachedException
     * @throws LogicException when the list is read below none of them
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $records = array_merge(
            ...array_map($this->list, $this->plans($query->parent)),
        );
        $page = NumberedRecord::listOf($records)->find(
            RequestQuery::ofNumbered($query),
        );

        return new Slice($page->items, $page->totalCount);
    }

    /**
     * @return list<RollbackPlan> in the order the rollback takes them
     *
     * @throws JobRollbackRefusedException
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     * @throws UnreachedException
     * @throws LogicException when the parent is of another type
     */
    private function plans(?ParentScope $parent): array
    {
        if ('migrationRuns' === $parent?->type) {
            return [
                ($this->readRollbackPlan)()->ofRun(
                    new RunId((int) $parent->id),
                ),
            ];
        }

        if ('sites' === $parent?->type) {
            return [
                ($this->readRollbackPlan)()->ofSite(
                    new SiteId((int) $parent->id),
                ),
            ];
        }

        if ('jobSites' === $parent?->type) {
            [$jobNumber, $siteNumber] = PairIdCodec::numbers($parent->id);

            return ($this->readJobRollbackPlan)()->executedOn(
                new JobId($jobNumber),
                new SiteId($siteNumber),
            );
        }

        throw new LogicException(
            'a list of the plan of a rollback is read below its run, a site or a site of a job alone',
        );
    }
}
