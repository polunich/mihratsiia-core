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

namespace Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs;

use DateTimeInterface;
use Override;
use Polunich\Mihratsiia\Core\Job\Application\Read\View;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Domain\Stoppages\StopCause;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecords;
use Polunich\Mihratsiia\Core\Shared\Domain\JobId;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the rows WP-CLI prints of jobs: the record code outside the core reads
 * (`JobRecord`), each attribute of the resource of the REST API a field
 * named in the case of WP-CLI, then the fields each module adds
 *
 * @extends Rows<View, JobId>
 */
final readonly class JobRows extends Rows
{
    public const array FIELDS = [
        'id' => 'the id of the job, which the other commands of the group'
            . ' take',
        'network_id' => 'the network whose sites the job runs over;'
            . ' 1 on a single site',
        'parameters' => 'what the job asks of each site, as JSON: its `kind`,'
            . ' as `<module>/<kind>`, the name the module that does it gives'
            . ' it, and the members of the kind',
        'site_filter' => 'the sites the job covers, as JSON, written as'
            . ' the REST API writes the filter of its sites list;'
            . ' empty for every site WordPress does not block',
        'state' => '`running`, `completed`, `stopped`, or `abandoned` where'
            . ' no process performs it and no step of it came for a while',
        'conclusion' => '`success`; `warning` where a site came to a warning,'
            . ' an operator stopped the job, or it is abandoned; `error`'
            . ' where a site came to an error, or the job stopped on the lock,'
            . ' on a failure or as its network is gone',
        'concurrency' => 'how many steps of it a client of the REST API or code'
            . ' may have under way at a time',
        'site_count'       => 'the sites its filter kept when it started',
        'finished_count'   => 'the sites whose last call ended them',
        'completed_count'  => 'the sites it completed',
        'unreached_count'  => 'the sites no process served',
        'incomplete_count' => 'the sites left with work not done, which'
            . ' the job does not call again',
        'entry_point' => 'where the job came in',
        'trigger'     => 'what made the core start it on its own; empty where'
            . ' an operator or code asked',
        'user_id'   => 'who started it, 0 for no one',
        'user_name' => 'the name WordPress shows for who started it; empty'
            . ' for no one and for a user deleted since',
        'stop_cause' => 'why it stopped: `operator`, `lock held`, `failure`'
            . ' or `network gone`',
        'stop_reason'   => 'what failed, or who holds the lock',
        'start_time'    => 'when it started, as `2026-01-31T12:00:00+00:00`',
        'activity_time' => 'when a step last recorded something',
        'finish_time'   => 'when it finished; empty for a job that never did',
    ];

    /**
     * @param list<Columns<JobId>> $columns the fields each module adds
     */
    public function __construct(
        array $columns,
        private JobRecords $records,
        private Printer $printer,
    ) {
        parent::__construct($columns);
    }

    /**
     * @param non-empty-list<View> $items
     *
     * @return list<array{
     *     id: int,
     *     network_id: int,
     *     parameters: string,
     *     site_filter: string|null,
     *     state: value-of<State>,
     *     conclusion: value-of<Conclusion>,
     *     concurrency: int,
     *     site_count: int,
     *     finished_count: int,
     *     completed_count: int,
     *     unreached_count: int,
     *     incomplete_count: int,
     *     entry_point: value-of<EntryPoint>,
     *     trigger: value-of<Trigger>|null,
     *     user_id: int,
     *     user_name: string|null,
     *     stop_cause: value-of<StopCause>|null,
     *     stop_reason: string|null,
     *     start_time: string,
     *     activity_time: string,
     *     finish_time: string|null,
     * }>
     */
    #[Override]
    protected function valuesOf(array $items): array
    {
        UserName::prime(array_map(
            static fn(View $view): int => $view->job->origin->userId,
            $items,
        ));

        $rows = [];

        foreach ($items as $item) {
            $job        = $this->records->ofJob($item);
            $stopReason = $job->stopReason;

            $rows[] = [
                'id'          => $job->id,
                'network_id'  => $job->networkId,
                'parameters'  => Json::encode($job->parameters),
                'site_filter' => null === $job->siteFilter
                    ? null
                    : Json::encode($job->siteFilter),
                'state'            => $job->state->value,
                'conclusion'       => $job->conclusion->value,
                'concurrency'      => $job->concurrency,
                'site_count'       => $job->siteCount,
                'finished_count'   => $job->finishedCount,
                'completed_count'  => $job->completedCount,
                'unreached_count'  => $job->unreachedCount,
                'incomplete_count' => $job->incompleteCount,
                'entry_point'      => $job->entryPoint->value,
                'trigger'          => $job->trigger?->value,
                'user_id'          => $job->userId,
                'user_name'        => $job->userName,
                'stop_cause'       => $job->stopCause?->value,
                'stop_reason'      => null === $stopReason
                    ? null
                    : $this->printer->reason($stopReason),
                'start_time'    => $job->startTime->format(DateTimeInterface::ATOM),
                'activity_time' => $job->activityTime->format(
                    DateTimeInterface::ATOM,
                ),
                'finish_time' => $job->finishTime?->format(DateTimeInterface::ATOM),
            ];
        }

        return $rows;
    }

    /**
     * @param View $item
     */
    #[Override]
    protected function key(mixed $item): JobId
    {
        return $item->job->id;
    }
}
