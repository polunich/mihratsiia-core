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
use Polunich\Mihratsiia\Core\Ledger\Application\Status\Overviews\ReadSiteOverview;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteArgument;

/**
 * `wp mihratsiia migration site-overview get`
 */
final readonly class GetSiteOverview implements Tabular
{
    /**
     * @param Closure(): ReadSiteOverview $readSiteOverview
     */
    public function __construct(
        private Closure $readSiteOverview,
        private SiteOverviewRows $rows,
        private SiteArgument $argument,
        private Console $console,
        private Printer $printer,
    ) {}

    #[Override]
    public function rows(): SiteOverviewRows
    {
        return $this->rows;
    }

    /**
     * shows the migrations of a site at a glance, keeping nothing
     *
     * the migrations of the installation, of the network and of the site
     * are counted as they stand now, by a process of the site;
     * `wp mihratsiia migration status` lists them.
     * what the last check of the site found, those above it left out,
     * is among the fields of `wp mihratsiia site get`
     *
     * ## OPTIONS
     *
     * <site>
     * : the id of the site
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
     * * 1: the network has no site of the id, the id is no positive integer,
     *   `--field` or `--fields` names a field the row does not have,
     *   no process of the site answered, a plugin or theme of the site
     *   registers its extension wrongly, the overview could not be read,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration site-overview get 2
     *     wp mihratsiia migration site-overview get 2 --format=json
     *     wp mihratsiia migration site-overview get 2 --field=failed_count
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $siteId  = $this->argument->id($args[0]);

        try {
            $this->console->items(
                $options->output(),
                $this->rows()->of([($this->readSiteOverview)()($siteId)]),
                array_keys($this->rows()->fields()),
            );
        } catch (
            UnreachedException
            |InvalidExtensionException
            |ListenerFailedException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }
    }
}
