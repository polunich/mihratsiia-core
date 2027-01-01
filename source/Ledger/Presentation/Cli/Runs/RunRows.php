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

use DateTimeInterface;
use Override;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Run;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunKind;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState;
use Polunich\Mihratsiia\Core\Migration\Presentation\RestApi\Refusals;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;
use Polunich\Mihratsiia\Core\Shared\Presentation\UserName;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * the rows WP-CLI prints of runs: each attribute of the resource
 * of the REST API a field named in the case of WP-CLI,
 * beside the site and its address
 *
 * @extends Rows<Run, RunId>
 */
final readonly class RunRows extends Rows
{
    public const array FIELDS = [
        'id' => 'the id of the run, which `run get`'
            . ' and `outcome list` take',
        'kind'       => 'what the run did to the ledger',
        'network_id' => 'the network of the site as the run began;'
            . ' 1 on a single site',
        'site_id' => 'the site whose process executed the run',
        'url'     => 'the address of the site as `--url` takes it;'
            . ' `site <id>` for a site the network holds no longer',
        'job_id'        => 'the job the run was a step of',
        'undone_run_id' => 'the run a rollback undid; empty for a run'
            . ' of every other kind',
        'entry_point' => 'where the work came in',
        'trigger'     => 'what made the Mihratsiia core run on its own;'
            . ' empty where an operator or code asked',
        'user_id'   => 'who asked, 0 for no one',
        'user_name' => 'the name WordPress shows for who asked; empty'
            . ' for no one and for a user deleted since',
        'state' => '`running`, `finished`, or `abandoned` where the process'
            . ' that executed the run died, or a failure ended it,'
            . ' before it recorded its end',
        'conclusion' => 'what the run came to: `error` where a migration'
            . ' failed, `warning` where the run refused an extension'
            . ' or a migration, `success` otherwise; empty for a run'
            . ' that did not finish',
        'changed_count' => 'what the run changed; empty for a run that did not'
            . ' finish, as the two counts below',
        'failed_count'  => 'the migrations that failed, or whose undoing did',
        'refusal_count' => 'the extensions and migrations the run refused',
        'is_complete'   => '`no` where a time limit stopped a migrate run'
            . ' or a rollback before its end,'
            . ' `yes` where none did;'
            . ' empty for a run of every other kind and for one that did not'
            . ' finish',
        'refusals' => 'the extensions and migrations the run refused, as JSON,'
            . ' each with its `subject`, its `reason` and its `targetKinds`:'
            . ' `installation`, `network` and `site` where the refusal held'
            . ' a migration of that kind back',
        'start_time'  => 'when the run began, as `2026-01-31T12:00:00+00:00`',
        'finish_time' => 'when the run finished; empty while it runs,'
            . ' and where it was abandoned',
    ];

    public function __construct(
        private Printer $printer,
    ) {
        parent::__construct([]);
    }

    /**
     * @param non-empty-list<Run> $items
     *
     * @return list<array{
     *     id: int,
     *     kind: value-of<RunKind>,
     *     network_id: int,
     *     site_id: int,
     *     url: string,
     *     job_id: int,
     *     undone_run_id: int|null,
     *     entry_point: value-of<EntryPoint>,
     *     trigger: value-of<Trigger>|null,
     *     user_id: int,
     *     user_name: string|null,
     *     state: value-of<RunState>,
     *     conclusion: value-of<Conclusion>|null,
     *     changed_count: int|null,
     *     failed_count: int|null,
     *     refusal_count: int|null,
     *     is_complete: 'yes'|'no'|null,
     *     refusals: string,
     *     start_time: string,
     *     finish_time: string|null,
     * }>
     */
    #[Override]
    protected function valuesOf(array $items): array
    {
        $addresses = $this->printer->addresses(array_map(
            static fn(Run $run): SiteId => $run->siteId,
            $items,
        ));
        UserName::prime(array_map(
            static fn(Run $run): int => $run->origin->userId,
            $items,
        ));

        $rows = [];

        foreach ($items as $item) {
            $rows[] = [
                'id'            => $item->id->value,
                'kind'          => $item->kind->value,
                'network_id'    => $item->networkId->value,
                'site_id'       => $item->siteId->value,
                'url'           => $addresses[$item->siteId->value],
                'job_id'        => $item->jobId->value,
                'undone_run_id' => $item->undoneRunId?->value,
                'entry_point'   => $item->origin->entryPoint->value,
                'trigger'       => $item->origin->trigger?->value,
                'user_id'       => $item->origin->userId,
                'user_name'     => UserName::of($item->origin->userId),
                'state'         => $item->state->value,
                'conclusion'    => $item->counts?->conclusion()->value,
                'changed_count' => $item->counts?->changedCount,
                'failed_count'  => $item->counts?->failedCount,
                'refusal_count' => $item->counts?->refusalCount,
                // words, as a table prints false as an empty cell
                'is_complete' => match ($item->isComplete) {
                    null  => null,
                    true  => 'yes',
                    false => 'no',
                },
                'refusals' => Json::encode(
                    Refusals::worded(
                        $item->refusals,
                        $this->printer->reason(...),
                    ),
                ),
                'start_time'  => $item->startTime->format(DateTimeInterface::ATOM),
                'finish_time' => $item->finishTime?->format(
                    DateTimeInterface::ATOM,
                ),
            ];
        }

        return $rows;
    }

    /**
     * @param Run $item
     */
    #[Override]
    protected function key(mixed $item): RunId
    {
        return $item->id;
    }
}
