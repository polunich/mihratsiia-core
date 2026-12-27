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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what a process of each site found when it last checked it,
 * one summary per site. a site whose checks began and kept nothing has none.
 * the summaries read together are those of the sites of the network
 * the process serves
 */
interface StatusSummaries
{
    /**
     * whether the ledger, which the summaries are a part of, is there.
     * a check that begins creates it where it is not
     *
     * @throws DatabaseException
     */
    public function isCreated(): bool;

    /**
     * counts a check of the site as begun, before it reads anything.
     * two checks of one site may run at once,
     * and the one that began later read the site no earlier than the other,
     * so its number decides between them where a clock,
     * read to the second in each process, cannot
     *
     * @return int the number of the check among those of the site, from 1
     *
     * @throws DatabaseException
     */
    public function beginCheck(SiteId $siteId): int;

    /**
     * keeps what the check found,
     * clearing a reason no process of the site could be asked,
     * unless a check of the site that began later is kept.
     * the site has changed since the check (`StatusSummary::$hasSiteChanged`)
     * where it was marked so (`markChanged()`) no earlier
     * than the process of the check began to load the code,
     * and where it moved to another network than the one of that process
     *
     * @param int $checkNumber the number `beginCheck()` gave the check
     * @param int $codeAgeMicroseconds how long ago the process began to load
     *                                 the code of the site (`LoadedCode`)
     *
     * @return bool whether it is kept
     *
     * @throws DatabaseException
     */
    public function record(
        StatusSummary $summary,
        int $checkNumber,
        int $codeAgeMicroseconds,
    ): bool;

    /**
     * keeps why no process of the site could be asked,
     * beside what its last check found
     *
     * @throws DatabaseException
     */
    public function recordError(SiteId $siteId, Reason $error): void;

    /**
     * keeps that the site runs other plugins or another theme from this moment
     * on. it creates no ledger, and keeps nothing where none is there
     *
     * @throws DatabaseException
     */
    public function markChanged(SiteId $siteId): void;

    /**
     * keeps the same of every site of the network (`markChanged()`)
     *
     * @throws DatabaseException
     */
    public function markEveryChanged(NetworkId $networkId): void;

    /**
     * @return array<int, StatusSummary> by the value of the site id;
     *                                   a site that never recorded one has none
     *
     * @throws DatabaseException
     */
    public function all(): array;

    /**
     * the summaries of the sites of the given ids that recorded one
     *
     * @param list<SiteId> $siteIds
     *
     * @return array<int, StatusSummary> by the value of the site id
     *
     * @throws DatabaseException
     */
    public function load(array $siteIds): array;

    /**
     * when the site checked longest ago was checked: no summary holds
     * an earlier check; null where no site was checked
     *
     * @throws DatabaseException
     */
    public function oldestCheckTime(): ?DateTimeImmutable;

    /**
     * @throws DatabaseException
     */
    public function remove(SiteId $siteId): void;
}
