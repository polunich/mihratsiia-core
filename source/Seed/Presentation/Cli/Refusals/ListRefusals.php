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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Refusals;

use Closure;
use Polunich\Mihratsiia\Core\Job\Domain\NotFoundException;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Seed\Application\ReadRefusals;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\KeptRefusal;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteArgument;

/**
 * `wp mihratsiia seed refusal list`
 */
final readonly class ListRefusals
{
    private const array FIELDS = [
        'id',
        'site_id',
        'subject',
        'reason',
        'target_kinds',
    ];

    /**
     * @param Closure(): ReadRefusals $readRefusals
     */
    public function __construct(
        private Closure $readRefusals,
        private JobArgument $jobArgument,
        private SiteArgument $siteArgument,
        private QueryOptions $queryOptions,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * lists the plugins and themes whose seeds a job did not run, and why
     *
     * each site of the job tells them for itself, in its last call.
     * they come in the order they were refused, unless `--sort` says otherwise:
     * a field sorts descending where it starts with `-`.
     * a job of another kind than `seed/run` has none.
     * `seed list` tells what a run on a site would refuse
     *
     * ## OPTIONS
     *
     * <job>
     * : the id of the job
     *
     * [--site=<id>]
     * : the refusals of one site of the job
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id` alone
     * ---
     * default: id
     * ---
     *
     * [--offset=<offset>]
     * : how many refusals to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many refusals to list at most, all of them where it is not given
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
     * each row is one plugin or theme refused on one site, with these fields:
     *
     * * id: the number of the refusal, which grows in the order
     *   the sites refused them
     * * site_id: the site whose process refused it
     * * subject: the id of the plugin or theme
     * * reason: why its seeds were not run
     * * target_kinds: what it held back seeds of, comma-separated:
     *   `installation`, `network`, `site`; empty where it held none back
     *
     * ## EXIT STATUS
     *
     * * 0: the refusals were listed
     * * 1: no job has the id, an id is no positive integer,
     *   `--sort` names a field the refusals are not sorted on,
     *   `--offset` or `--number` is no whole number,
     *   `--field` or `--fields` names a field the rows do not have,
     *   the history could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia seed refusal list 12
     *     wp mihratsiia seed refusal list 12 --site=3 --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $jobId   = $this->jobArgument->id($args[0]);
        $site    = $options->text('site');
        $siteId  = null === $site ? null : $this->siteArgument->id($site);
        $query   = new Query(
            order: $this->queryOptions->orders($options->text('sort')),
            window: $options->window(),
        );

        try {
            $refusals = ($this->readRefusals)()($jobId, $siteId, $query);
        } catch (NotFoundException|DatabaseException $exception) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->console->items(
            $options->output(),
            array_map($this->row(...), $refusals->items),
            self::FIELDS,
        );
    }

    /**
     * @return array{
     *     id: int,
     *     site_id: int,
     *     subject: string,
     *     reason: string,
     *     target_kinds: string,
     * }
     */
    private function row(KeptRefusal $kept): array
    {
        $refusal = $kept->refusal;

        return [
            'id'           => $kept->id,
            'site_id'      => $kept->siteId->value,
            'subject'      => $refusal->subject,
            'reason'       => $this->printer->reason($refusal->reason),
            'target_kinds' => implode(
                ',',
                array_map(
                    static fn(TargetKind $kind): string => $kind->value,
                    $refusal->targetKinds,
                ),
            ),
        ];
    }
}
