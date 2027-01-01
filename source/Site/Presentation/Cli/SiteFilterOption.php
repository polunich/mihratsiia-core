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

use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;

/**
 * the sites a command covers: `--site-filter`, as the REST API names
 * the filter of a job, or `--all-sites`.
 * a site wordpress blocks is covered only where the filter keeps it
 * or this process serves it: a process of WP-CLI reaches it,
 * as wordpress ends no command there
 */
final readonly class SiteFilterOption
{
    /**
     * the name of the option
     */
    public const string NAME = 'site-filter';

    private QueryOptions $options;

    public function __construct(
        Fields $fields,
        private Console $console,
    ) {
        $this->options = new QueryOptions(
            $fields,
            'sites',
            $console,
            '--' . self::NAME,
        );
    }

    /**
     * those `--site-filter` keeps, every site
     * that is not blocked with `--all-sites`, this process's own otherwise
     *
     * @return Filter|null null for every site that is not blocked
     */
    public function sites(Options $options, SiteId $servedSiteId): ?Filter
    {
        $filter = $this->options->filter($options->text(self::NAME));

        if (null === $filter) {
            return $options->sites($servedSiteId);
        }

        if ($options->coversAllSites()) {
            $this->console->fail(
                '--site-filter names the sites itself, so it goes without --all-sites',
            );
        }

        return $filter;
    }
}
