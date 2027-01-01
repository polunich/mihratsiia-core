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

namespace Polunich\Mihratsiia\Core\Seed\Presentation\Cli;

use Closure;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\RefusalPrinter;
use Polunich\Mihratsiia\Core\Seed\Application\ReadSeeds;
use Polunich\Mihratsiia\Core\Seed\Domain\Files\SeedFile;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia seed list`
 */
final readonly class ListSeeds
{
    private const array FIELDS = [
        'extension_id',
        'seed_name',
        'target_kind',
        'path',
    ];

    /**
     * @param Closure(): ReadSeeds $readSeeds
     */
    public function __construct(
        private Closure $readSeeds,
        private ExtensionOption $extensionOption,
        private RefusalPrinter $refusals,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * lists the seeds of the plugins and themes this site runs
     *
     * the seeds of the installation, of the network and of this site come
     * in the order a run takes them. a warning names each plugin or theme
     * whose seeds a run would refuse, and why, as one with migrations to apply.
     * a file is found by its name and not loaded, so what it returns
     * is seen by a run alone
     *
     * ## OPTIONS
     *
     * [--extension=<ids>]
     * : comma-separated extension ids. default: every one the site registers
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
     * each row is one seed, with these fields:
     *
     * * extension_id: the plugin or theme the seed belongs to
     * * seed_name: the file name of the seed without `.php`
     * * target_kind: what it fills: `installation`, `network` or `site`
     * * path: the file
     *
     * ## EXIT STATUS
     *
     * * 0: the seeds were listed, those a run would refuse among them
     * * 1: a plugin or theme registers its migrations or seeds wrongly,
     *   an id of `--extension` breaks its rule, `--field` or `--fields`
     *   names a field the rows do not have, the database could not be read,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia seed list
     *     wp mihratsiia seed list --extension=shop --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options      = new Options($assocArgs, $this->console);
        $extensionIds = $this->extensionOption->extensionIds($options);

        try {
            $list = ($this->readSeeds)()(new SeedSelection($extensionIds));
        } catch (
            InvalidExtensionException
            |ListenerFailedException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }

        $this->refusals->print($list->refusals);
        $this->console->items(
            $options->output(),
            array_map(self::row(...), $list->seeds),
            self::FIELDS,
        );
    }

    /**
     * @return array{
     *     extension_id: string,
     *     seed_name: string,
     *     target_kind: value-of<TargetKind>,
     *     path: string,
     * }
     */
    private static function row(SeedFile $seed): array
    {
        return [
            'extension_id' => $seed->extensionId->value,
            'seed_name'    => $seed->name->value,
            'target_kind'  => $seed->targetKind->value,
            'path'         => $seed->path,
        ];
    }
}
