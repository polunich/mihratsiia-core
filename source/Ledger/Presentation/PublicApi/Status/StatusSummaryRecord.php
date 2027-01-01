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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\ToldSummary;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;

/**
 * what a process of a site found
 * when it last checked the migrations of the site, those above it left out,
 * read once, as the REST API and WP-CLI tell it beside the site.
 * the counts are as old as `checkTime`,
 * and stay where a later attempt to ask the site failed, which `error` tells;
 * `isStale` tells where they may be out of date
 *
 * @api
 */
final readonly class StatusSummaryRecord
{
    /**
     * @param int|null $outstandingCount the migrations a migrate
     *                                   run would apply,
     *                                   the failed ones among them;
     *                                   null while the site was never checked,
     *                                   as the other counts are
     * @param int|null $failedCount the migrations whose last attempt failed
     * @param int|null $invalidCount the applied migrations a migrate run
     *                               refuses their extension over
     * @param int|null $refusalCount the extensions and migrations a migrate run
     *                               would refuse, which hold back a migration
     *                               of the site
     * @param DateTimeImmutable|null $checkTime when the site was checked last;
     *                                          null while it never was
     * @param Reason|null $error why no process of the site could be asked
     *                           the last time; null where one was
     * @param bool|null $isStale whether the check is stale,
     *                           so the counts may be out of date: the plugins
     *                           or the theme of the site changed since;
     *                           what it read of an extension differs since,
     *                           as a migration file of the site,
     *                           whether its code is installed,
     *                           runs on the network or can be read,
     *                           and why a run refuses it;
     *                           or the code of an extension changed
     *                           and a site checked since registers it
     *                           in a form this site does not hold.
     *                           a check of the site clears it;
     *                           null while the site was never checked
     */
    public function __construct(
        public int $siteId,
        public ?int $outstandingCount,
        public ?int $failedCount,
        public ?int $invalidCount,
        public ?int $refusalCount,
        public ?DateTimeImmutable $checkTime,
        public ?Reason $error,
        public ?bool $isStale,
    ) {}

    /**
     * @internal
     */
    public static function fromSummary(ToldSummary $told): self
    {
        return self::of($told->summary, isStale: $told->isStale);
    }

    /**
     * what a check found as it ran, which nothing made stale yet
     *
     * @internal
     */
    public static function fromCheck(StatusSummary $summary): self
    {
        return self::of($summary, isStale: false);
    }

    private static function of(StatusSummary $summary, ?bool $isStale): self
    {
        return new self(
            $summary->siteId->value,
            $summary->outstandingCount,
            $summary->failedCount,
            $summary->invalidCount,
            $summary->refusalCount,
            $summary->checkTime,
            $summary->error,
            isStale: $isStale,
        );
    }
}
