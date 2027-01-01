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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Outcomes;

use Closure;
use DateTimeInterface;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Seed\Application\ReadOutcomes;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\KeptOutcome;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\OutcomeFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\State;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia seed outcome list`
 */
final readonly class ListOutcomes
{
    private const array FIELDS = [
        'id',
        'extension_id',
        'seed_name',
        'target',
        'state',
        'start_time',
        'finish_time',
        'error',
        'messages',
    ];

    /**
     * @param Closure(): ReadOutcomes $readOutcomes
     */
    public function __construct(
        private Closure $readOutcomes,
        private JobArgument $argument,
        private StateOption $stateOption,
        private QueryOptions $queryOptions,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * lists what each seed came to on each target in a job
     *
     * the outcomes come in the order the seeds began, unless `--sort` says
     * otherwise: a field sorts descending where it starts with `-`.
     * a job of another kind than `seed/run` has none
     *
     * ## OPTIONS
     *
     * <job>
     * : the id of the job
     *
     * [--state=<states>]
     * : comma-separated states: running, paused, completed, failed
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id`, `state`
     * ---
     * default: id
     * ---
     *
     * [--offset=<offset>]
     * : how many outcomes to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many outcomes to list at most, all of them where it is not given
     *
     * [--field=<field>]
     * : the one field to print, its value alone for each row
     *
     * [--fields=<fields>]
     * : the fields to print, comma-separated; every field where not given
     *
     * [--format=<format>]
     * : render output in a particular format
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     *   - count
     * ---
     *
     * ## AVAILABLE FIELDS
     *
     * each row is what one seed came to on one target, with these fields:
     *
     * * id: the number of the outcome, which grows in the order
     *   the seeds began
     * * extension_id: the plugin or theme the seed belongs to
     * * seed_name: the file name of the seed without `.php`
     * * target: `installation`, `network <id>` or `site <id>`
     * * state: `running`; `paused`, a batched seed the time limit stopped,
     *   which the next call of the job goes on with; `completed` or `failed`
     * * start_time: when the job first ran the seed there,
     *   as `2026-01-31T12:00:00+00:00`
     * * finish_time: when the seed completed or failed; empty before
     * * error: why the seed failed; empty where it did not fail
     * * messages: the lines the seed logged, as JSON
     *
     * ## EXIT STATUS
     *
     * * 0: the outcomes were listed
     * * 1: no job has the id, the id is no positive integer,
     *   a state is none of those above, `--sort` names a field the outcomes
     *   are not sorted on, `--offset` or `--number` is no whole number,
     *   `--field` or `--fields` names a field the rows do not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia seed outcome list 12
     *     wp mihratsiia seed outcome list 12 --state=failed
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $jobId   = $this->argument->id($args[0]);
        $states  = $this->stateOption->states($options);
        $query   = new Query(
            null === $states ? null : OutcomeFields::inStates($states),
            $this->queryOptions->orders($options->text('sort')),
            $options->window(),
        );

        try {
            $outcomes = ($this->readOutcomes)()($jobId, $query);
        } catch (NotFoundException|DatabaseException $exception) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->console->items(
            $options->output(),
            array_map($this->row(...), $outcomes->items),
            self::FIELDS,
        );
    }

    /**
     * @return array{
     *     id: int,
     *     extension_id: string,
     *     seed_name: string,
     *     target: string,
     *     state: value-of<State>,
     *     start_time: string,
     *     finish_time: string|null,
     *     error: string|null,
     *     messages: string,
     * }
     */
    private function row(KeptOutcome $kept): array
    {
        $outcome = $kept->outcome;
        $error   = $outcome->error;

        return [
            'id'           => $kept->id,
            'extension_id' => $outcome->seedId->extensionId->value,
            'seed_name'    => $outcome->seedId->seedName->value,
            'target'       => $outcome->target->label(),
            'state'        => $outcome->state->value,
            'start_time'   => $outcome->startTime->format(DateTimeInterface::ATOM),
            'finish_time'  => $outcome->finishTime?->format(
                DateTimeInterface::ATOM,
            ),
            'error'    => null === $error ? null : $this->printer->reason($error),
            'messages' => Json::encode($outcome->messages),
        ];
    }
}
