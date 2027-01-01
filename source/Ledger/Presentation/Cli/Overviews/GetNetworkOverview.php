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
use Override;
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadNetworkOverview;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia migration network-overview get`
 */
final readonly class GetNetworkOverview implements Tabular
{
    /**
     * @param Closure(): ReadNetworkOverview $readNetworkOverview
     */
    public function __construct(
        private Closure $readNetworkOverview,
        private NetworkOverviewRows $rows,
        private Console $console,
        private Printer $printer,
    ) {}

    #[Override]
    public function rows(): NetworkOverviewRows
    {
        return $this->rows;
    }

    /**
     * shows the migrations of the network at a glance, keeping nothing
     *
     * the sites are counted by what their last checks found,
     * so no site is asked;
     * `wp mihratsiia site list --filter` lists the sites of each count.
     * the migrations of the network itself are counted as they stand now,
     * whichever site registers them;
     * `wp mihratsiia migration status` lists those the site
     * of the command registers
     *
     * ## OPTIONS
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
     * ---
     *
     * ## AVAILABLE FIELDS
     *
     * the one row is the overview, with these fields:
     *
     * ## EXIT STATUS
     *
     * * 0: the overview was shown
     * * 1: `--field` or `--fields` names a field the row does not have,
     *   a plugin or theme registers its extension wrongly, the overview
     *   could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration network-overview get
     *     wp mihratsiia migration network-overview get --format=json
     *     wp mihratsiia migration network-overview get --field=site_count
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);

        try {
            $this->console->items(
                $options->output(),
                $this->rows()->of([($this->readNetworkOverview)()()]),
                array_keys($this->rows()->fields()),
            );
        } catch (
            InvalidExtensionException
            |ListenerFailedException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }
    }
}
