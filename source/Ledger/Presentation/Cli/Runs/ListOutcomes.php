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
use Polunich\Mihratsiia\Core\Ledger\Application\Runs\RunReader;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Result;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\RunOutcome;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia migration outcome list`
 */
final readonly class ListOutcomes
{
    private const array FIELDS = [
        'id',
        'extension_id',
        'migration_name',
        'target',
        'target_count',
        'result',
        'duration_milliseconds',
        'error',
        'messages',
    ];

    /**
     * @param Closure(): RunReader $runReader
     */
    public function __construct(
        private Closure $runReader,
        private RunArgument $argument,
        private QueryOptions $queryOptions,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * lists what each migration came to in a run
     *
     * the migrations come in the order they ended in the run,
     * unless `--sort` says otherwise:
     * a field sorts descending where it starts with `-`
     *
     * ## OPTIONS
     *
     * <run>
     * : the id of the run, as status shows it in `run_id`
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id` alone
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
     * each row is what one migration came to in the run, with these fields:
     *
     * * id: the place of the outcome in the run
     * * extension_id: the plugin or theme the migration belongs to
     * * migration_name: the file name of the migration without `.php`
     * * target: `installation`, `network <id>` or `site <id>`;
     *   `every target` where the run changed every target that recorded
     *   the migration, as a repair that realigns it does
     * * target_count: how many targets the run changed where `target`
     *   is `every target`; empty where it names one, and for a run
     *   of a version of the core below 1.0.0-rc.3, which counted none
     * * result: what the migration came to
     * * duration_milliseconds: how long the migration ran, in milliseconds
     * * error: why the migration failed; empty where it did not fail
     * * messages: the lines the migration logged, as JSON
     *
     * ## EXIT STATUS
     *
     * * 0: the outcomes were listed
     * * 1: no run has the id, the id is no positive integer,
     *   `--sort` names a field the outcomes are not sorted on,
     *   `--offset` or `--number` is no whole number, `--field` or `--fields`
     *   names a field the rows do not have, the history could not be read,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration outcome list 12
     *     wp mihratsiia migration outcome list 12 --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $runId   = $this->argument->id($args[0]);
        $query   = new Query(
            order: $this->queryOptions->orders($options->text('sort')),
            window: $options->window(),
        );

        try {
            $outcomes = $this->outcomes($runId, $query);
        } catch (DatabaseException|LockUnavailableException $exception) {
            $this->console->fail($exception->getMessage());
        }

        $this->console->items(
            $options->output(),
            array_map($this->row(...), $outcomes),
            self::FIELDS,
        );
    }

    /**
     * @return list<NumberedRecord<RunOutcome>>
     *
     * @throws DatabaseException
     * @throws LockUnavailableException
     */
    private function outcomes(RunId $runId, Query $query): array
    {
        $reader = ($this->runReader)();

        if (null === $reader->find($runId)) {
            $this->console->fail(sprintf('run %d was not found', $runId->value));
        }

        return $reader->outcomesOf($runId, $query)->items;
    }

    /**
     * @param NumberedRecord<RunOutcome> $numbered
     *
     * @return array{
     *     id: int,
     *     extension_id: string,
     *     migration_name: string,
     *     target: string,
     *     target_count: int|null,
     *     result: value-of<Result>,
     *     duration_milliseconds: int,
     *     error: string|null,
     *     messages: string,
     * }
     */
    private function row(NumberedRecord $numbered): array
    {
        $outcome = $numbered->record;
        $error   = $outcome->error;

        return [
            'id'             => $numbered->number,
            'extension_id'   => $outcome->migrationId->extensionId->value,
            'migration_name' => $outcome->migrationId->migrationName->value,
            'target'         => $outcome->target?->label()
                ?? 'every target',
            'target_count'          => $outcome->targetCount,
            'result'                => $outcome->result->value,
            'duration_milliseconds' => $outcome->durationMilliseconds,
            'error'                 => null === $error
                ? null
                : $this->printer->reason($error),
            'messages' => Json::encode($outcome->messages),
        ];
    }
}
