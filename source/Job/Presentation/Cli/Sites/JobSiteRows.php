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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites;

use DateTimeInterface;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSite;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteState;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecords;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the rows WP-CLI prints of the sites of a job: the record code outside
 * the core reads (`JobSiteRecord`), each attribute of the resource
 * of the REST API a field named in the case of WP-CLI, beside the site
 * and its address, then the fields each module adds
 *
 * @extends Rows<JobSite, array{JobId, SiteId}>
 */
final readonly class JobSiteRows extends Rows
{
    public const array FIELDS = [
        'site_id' => 'the id of the site',
        'url'     => 'the address of the site as `--url` takes it; `site <id>`'
            . ' for a site the network no longer has',
        'state' => '`running`, `completed`, `incomplete`, `unreached`'
            . ' or `failed`',
        'conclusion' => 'what the site came to when its last call ended;'
            . ' empty while its first call runs',
        'call_count' => 'how often the job called the site: a site whose work'
            . ' was not done is called again, as long as its calls move that'
            . ' work on',
        'reason' => 'why no process of the site served the call, why the call'
            . ' failed, or why the site was left incomplete',
        'start_time' => 'when the job reached the site,'
            . ' as `2026-01-31T12:00:00+00:00`',
        'finish_time' => 'when the last call of the site ended it; empty while'
            . ' it is to be called again',
    ];

    /**
     * @param list<Columns<array{JobId, SiteId}>> $columns the fields
     *                                                     each module adds
     */
    public function __construct(
        array $columns,
        private JobRecords $records,
        private Printer $printer,
    ) {
        parent::__construct($columns);
    }

    /**
     * @param non-empty-list<JobSite> $items
     *
     * @return list<array{
     *     site_id: int,
     *     url: string,
     *     state: value-of<JobSiteState>,
     *     conclusion: value-of<Conclusion>|null,
     *     call_count: int,
     *     reason: string|null,
     *     start_time: string,
     *     finish_time: string|null,
     * }>
     */
    #[Override]
    protected function valuesOf(array $items): array
    {
        $addresses = $this->printer->addresses(array_map(
            static fn(JobSite $site): SiteId => $site->id,
            $items,
        ));
        $rows = [];

        foreach ($items as $item) {
            $site   = $this->records->ofSite($item);
            $reason = $site->reason;

            $rows[] = [
                'site_id'    => $site->siteId,
                'url'        => $addresses[$site->siteId],
                'state'      => $site->state->value,
                'conclusion' => $site->conclusion?->value,
                'call_count' => $site->callCount,
                'reason'     => null === $reason
                    ? null
                    : $this->printer->reason($reason),
                'start_time'  => $site->startTime->format(DateTimeInterface::ATOM),
                'finish_time' => $site->finishTime?->format(
                    DateTimeInterface::ATOM,
                ),
            ];
        }

        return $rows;
    }

    /**
     * @param JobSite $item
     *
     * @return array{JobId, SiteId}
     */
    #[Override]
    protected function key(mixed $item): array
    {
        return [$item->jobId, $item->id];
    }
}
