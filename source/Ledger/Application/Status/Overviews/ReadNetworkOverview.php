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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadNetworkStatus;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\NetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Overviews\SummaryOverview;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Comparison;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Field;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Order;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;

/**
 * reads the migrations of the network at a glance (`NetworkOverview`)
 * without a check: the sites are counted by the fields of their summaries
 * a query of sites filters by (`StatusSummaryFields`), in one pass
 * (`SiteDirectory::countEach()`), and the migrations of the installation
 * and of the network are read whichever site registers them
 * (`ReadNetworkStatus`).
 * a site wordpress blocks is counted apart: a job of every site
 * leaves it out, so what its last check found would never leave the counts.
 * it records nothing and starts nothing
 *
 * @internal
 */
final readonly class ReadNetworkOverview
{
    public function __construct(
        private SiteDirectory $directory,
        private StatusSummaries $summaries,
        private ReadNetworkStatus $readNetworkStatus,
    ) {}

    /**
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(): NetworkOverview
    {
        $checked = self::notBlocked(Filter::where(
            StatusSummaryFields::checkTime(),
            Comparison::IsNull,
            false,
        ));

        $counts = $this->directory->countEach([
            'site'    => SiteFields::notBlocked(),
            'blocked' => Filter::where(
                SiteFields::isBlocked(),
                Comparison::Equal,
                true,
            ),
            'outstanding' => self::above(
                StatusSummaryFields::outstandingCount(),
            ),
            'failed'    => self::above(StatusSummaryFields::failedCount()),
            'invalid'   => self::above(StatusSummaryFields::invalidCount()),
            'refused'   => self::above(StatusSummaryFields::refusalCount()),
            'unreached' => self::notBlocked(Filter::where(
                StatusSummaryFields::error(),
                Comparison::IsNull,
                false,
            )),
            'checked' => $checked,
            'stale'   => self::notBlocked(Filter::where(
                StatusSummaryFields::isStale(),
                Comparison::Equal,
                true,
            )),
        ]);

        return new NetworkOverview(
            new SummaryOverview(
                outstandingSiteCount: $counts['outstanding'],
                failedSiteCount: $counts['failed'],
                invalidSiteCount: $counts['invalid'],
                refusedSiteCount: $counts['refused'],
                unreachedSiteCount: $counts['unreached'],
                checkedSiteCount: $counts['checked'],
                staleSiteCount: $counts['stale'],
                oldestCheckTime: $this->oldestCheckTime($checked),
            ),
            $counts['site'],
            $counts['blocked'],
            ($this->readNetworkStatus)()->status->counts(),
        );
    }

    /**
     * the sites whose summary holds a number above zero in the count
     */
    private static function above(Field $count): Filter
    {
        return self::notBlocked(
            Filter::where($count, Comparison::Greater, 0),
        );
    }

    /**
     * the sites of the filter wordpress does not block
     */
    private static function notBlocked(Filter $filter): Filter
    {
        return Filter::allOf(SiteFields::notBlocked(), $filter);
    }

    /**
     * @throws DatabaseException
     */
    private function oldestCheckTime(Filter $checked): ?DateTimeImmutable
    {
        $oldest = $this->directory->find(
            new Query(
                $checked,
                [new Order(StatusSummaryFields::checkTime())],
                new Window(0, 1),
            ),
        )->items[0]
            ?? null;

        if (null === $oldest) {
            return null;
        }

        return ($this->summaries->load(
            [$oldest->id],
        )[$oldest->id->value] ?? null)?->checkTime;
    }
}
