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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;

/**
 * what the runs of a job came to on each site of it, in the rows WP-CLI
 * prints of the sites of a job, as the relationship `migrationCounts`
 * of the site of a job gives it over the REST API
 *
 * @implements Columns<array{JobId, SiteId}>
 */
final readonly class JobSiteCountColumns implements Columns
{
    /**
     * @param Closure(): RunReader $runReader
     */
    public function __construct(
        private Closure $runReader,
    ) {}

    #[Override]
    public static function fields(): array
    {
        return [
            'changed_count' => 'what the runs of the job changed on the site;'
                . ' empty where none of them finished there',
            'failed_count'  => 'what failed in the runs, or whose undoing did',
            'refusal_count' => 'the extensions and migrations the runs'
                . ' refused',
        ];
    }

    /**
     * @param list<array{JobId, SiteId}> $keys
     *
     * @return array<int, array{
     *     changed_count: int,
     *     failed_count: int,
     *     refusal_count: int,
     * }>
     */
    #[Override]
    public function of(array $keys): array
    {
        $counts = ($this->runReader)()->countsOfJobSites($keys);
        $values = [];

        foreach ($keys as $position => [$jobId, $siteId]) {
            $count = $counts[$jobId->value][$siteId->value] ?? null;

            if (null !== $count) {
                $values[$position] = JobCountColumns::values($count);
            }
        }

        return $values;
    }
}
