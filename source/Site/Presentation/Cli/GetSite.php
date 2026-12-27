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

namespace Polunich\Mihratsiia\Core\Site\Presentation\Cli;

use Closure;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;

/**
 * `wp mihratsiia site get`
 */
final readonly class GetSite implements Tabular
{
    /**
     * @param Closure(): SiteDirectory $siteDirectory
     */
    public function __construct(
        private Closure $siteDirectory,
        private SiteRows $rows,
        private SiteArgument $argument,
        private Console $console,
    ) {}

    #[Override]
    public function rows(): SiteRows
    {
        return $this->rows;
    }

    /**
     * shows one site, with what each module keeps of it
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
     * the one row is the site, with the fields `wp mihratsiia site list`
     * gives a site:
     *
     * ## EXIT STATUS
     *
     * * 0: the site was shown
     * * 1: the network has no site of the id, the id is no positive integer,
     *   `--field` or `--fields` names a field the row does not have,
     *   the site could not be read, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia site get 2
     *     wp mihratsiia site get 2 --format=json
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);
        $siteId  = $this->argument->id($args[0] ?? '');

        try {
            $site = $this->site($siteId);
            $this->console->items(
                $options->output(),
                $this->rows()->of([$site]),
                array_keys($this->rows()->fields()),
            );
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    /**
     * @throws DatabaseException
     */
    private function site(SiteId $siteId): Site
    {
        $site = ($this->siteDirectory)()->load([$siteId])[$siteId->value]
            ?? null;

        if (null === $site) {
            $this->console->fail(
                sprintf('the network has no site %d', $siteId->value),
            );
        }

        return $site;
    }
}
