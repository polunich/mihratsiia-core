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

namespace Polunich\Mihratsiia\Core\App\Presentation\Cli;

use Closure;
use Polunich\Mihratsiia\Core\App\Application\CopyView;
use Polunich\Mihratsiia\Core\App\Application\ReadCopies;
use Polunich\Mihratsiia\Core\App\Domain\Standing;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

final readonly class ListCopies
{
    private const array FIELDS = [
        'version',
        'standing',
        'directory',
        'namespace',
        'required_php_version',
        'required_wordpress_version',
        'can_use_tables',
    ];

    /**
     * @param Closure(): ReadCopies $readCopies
     */
    public function __construct(
        private Closure $readCopies,
        private QueryOptions $queryOptions,
        private Console $console,
    ) {}

    /**
     * lists the copies of the core and what the selection made of each
     *
     * ## OPTIONS
     *
     * [--sort=<fields>]
     * : the fields to sort on, comma-separated: `id` alone
     * ---
     * default: id
     * ---
     *
     * [--offset=<offset>]
     * : how many copies to skip
     * ---
     * default: 0
     * ---
     *
     * [--number=<number>]
     * : how many copies to list at most, all of them where it is not given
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
     * each row is one copy, in the order the copies registered
     * unless `--sort` says otherwise, `-id` the other way.
     * Composer runs the registration of a version once in a process,
     * so a version that several plugins or themes bundle unprefixed is one row,
     * with the directory of the one WordPress loads first. the fields:
     *
     * * version: the version of the copy
     * * standing: `selected`, the copy that runs; `prefixed`, a copy
     *   a tool moved into another namespace, which never runs;
     *   `needs a newer php` and `needs a newer wordpress`,
     *   a copy whose minimum the site does not meet;
     *   `superseded`, a copy the site could run,
     *   as new as the selected one or older;
     *   `registered late`, a newer copy loaded after the selection,
     *   which runs from the next process
     * * directory: where the copy is, inside the plugin or theme
     *   that bundles it
     * * namespace: the namespace of its classes
     * * required_php_version: the lowest PHP the copy runs on
     * * required_wordpress_version: the lowest WordPress the copy runs on
     * * can_use_tables: `no` for a copy older than the lowest version
     *   of the core the tables need: where the site runs it,
     *   the core refuses to use them; `yes` for any other copy,
     *   and for every copy where no tables were made
     *
     * ## EXIT STATUS
     *
     * * 0: the copies were listed
     * * 1: `--sort` names a field the copies are not sorted on,
     *   `--offset` or `--number` is no whole number,
     *   `--field` or `--fields` names a field the rows
     *   do not have, the lowest version of the core the tables need
     *   could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia core-copy list
     *     wp mihratsiia core-copy list --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $query   = new Query(
            window: $options->window(),
            order: $this->queryOptions->orders($options->text('sort')),
        );

        try {
            $copies = array_column(
                ($this->readCopies)()($query)->items,
                'record',
            );
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }

        $this->console->items(
            $options->output(),
            array_map(self::row(...), $copies),
            self::FIELDS,
        );
    }

    /**
     * @return array{
     *     version: string,
     *     standing: value-of<Standing>,
     *     directory: string,
     *     namespace: string,
     *     required_php_version: string,
     *     required_wordpress_version: string,
     *     can_use_tables: 'yes'|'no',
     * }
     */
    private static function row(CopyView $view): array
    {
        $copy = $view->copy;

        return [
            'version'                    => $copy->version,
            'standing'                   => $view->standing->value,
            'directory'                  => $copy->directory,
            'namespace'                  => $copy->namespace,
            'required_php_version'       => $copy->requiredPhpVersion,
            'required_wordpress_version' => $copy->requiredWordPressVersion,
            // words, as a table prints false as an empty cell
            'can_use_tables' => $view->canUseTables ? 'yes' : 'no',
        ];
    }
}
