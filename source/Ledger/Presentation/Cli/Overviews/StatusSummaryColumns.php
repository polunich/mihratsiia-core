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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews;

use Closure;
use DateTimeInterface;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\ReadStatusSummaries;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\ToldSummary;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * what a process of each site found when it last checked the site,
 * in the rows WP-CLI prints of sites, as the relationship
 * `migrationStatusSummary` of a site gives it over the REST API;
 * a site never checked and never unreached has every field empty
 *
 * @implements Columns<SiteId>
 */
final readonly class StatusSummaryColumns implements Columns
{
    /**
     * @param Closure(): ReadStatusSummaries $readSummaries
     */
    public function __construct(
        private Closure $readSummaries,
        private Printer $printer,
    ) {}

    #[Override]
    public static function fields(): array
    {
        return [
            'outstanding_count' => 'the migrations of the site a migrate run'
                . ' would apply, as a process of the site last checked them:'
                . ' in the state `pending`, `failed`, `running` (a migrate'
                . ' run that died), `paused` or `outdated`, or `deleted`'
                . ' with the file back; `failed_count` tells the failed ones'
                . ' among them. empty where only why the site could not be'
                . ' asked is kept',
            'failed_count' => 'the migrations of the site in the state'
                . ' `failed`; the next migrate run tries them again',
            'invalid_count' => 'the applied migrations of the site whose'
                . ' checksum is `mismatched`; a migrate run refuses their'
                . ' extension until a repair',
            'refusal_count' => 'the extensions a migrate run of the site'
                . ' would refuse that hold back a migration of the site',
            'check_time' => 'when a process of the site last checked it,'
                . ' which the counts are as old as, as'
                . ' `2026-01-31T12:00:00+00:00`',
            'error' => 'why the last loopback request to a process of the site'
                . ' failed, beside what its last check found;'
                . ' empty once it checked itself again',
            'is_stale' => '`yes` where the check is stale, so the counts may'
                . ' be out of date: the plugins or the theme of the site'
                . ' changed since; what it read of an extension differs'
                . ' since, as a migration file of the site, whether its code'
                . ' is installed, runs on the network or can be read, and why'
                . ' a run refuses it; or the code of an extension changed and'
                . ' a site checked since registers it in a form this site does'
                . ' not hold. a check of the site clears it. `no` otherwise,'
                . ' empty where the site was never checked',
        ];
    }

    /**
     * @param list<SiteId> $keys
     *
     * @return array<int, array{
     *     outstanding_count: int|null,
     *     failed_count: int|null,
     *     invalid_count: int|null,
     *     refusal_count: int|null,
     *     check_time: string|null,
     *     error: string|null,
     *     is_stale: 'yes'|'no'|null,
     * }>
     */
    #[Override]
    public function of(array $keys): array
    {
        $summaries = ($this->readSummaries)()($keys);
        $values    = [];

        foreach ($keys as $position => $siteId) {
            $told = $summaries[$siteId->value] ?? null;

            if (null !== $told) {
                $values[$position] = $this->values($told);
            }
        }

        return $values;
    }

    /**
     * @return array{
     *     outstanding_count: int|null,
     *     failed_count: int|null,
     *     invalid_count: int|null,
     *     refusal_count: int|null,
     *     check_time: string|null,
     *     error: string|null,
     *     is_stale: 'yes'|'no'|null,
     * }
     */
    private function values(ToldSummary $told): array
    {
        $summary = $told->summary;
        $error   = $summary->error;

        return [
            'outstanding_count' => $summary->outstandingCount,
            'failed_count'      => $summary->failedCount,
            'invalid_count'     => $summary->invalidCount,
            'refusal_count'     => $summary->refusalCount,
            'check_time'        => $summary->checkTime?->format(
                DateTimeInterface::ATOM,
            ),
            'error'    => null === $error ? null : $this->printer->reason($error),
            'is_stale' => self::yesOrNo(value: $told->isStale),
        ];
    }

    /**
     * @return 'yes'|'no'|null
     */
    private static function yesOrNo(?bool $value): ?string
    {
        if (null === $value) {
            return null;
        }

        return $value ? 'yes' : 'no';
    }
}
