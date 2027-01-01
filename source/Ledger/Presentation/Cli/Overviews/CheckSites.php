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
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Domain\Check\CheckParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummary;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;

/**
 * `wp mihratsiia migration check`
 */
final readonly class CheckSites
{
    /**
     * @param Closure(): Sites $sites
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $sites,
        private SiteFilterOption $siteFilterOption,
        private Console $console,
        private Printer $printer,
    ) {}

    /**
     * checks the site: reads each migration, keeps the counts the network lists
     *
     * ## OPTIONS
     *
     * [--all-sites]
     * : check every site that is not blocked, each in a process of its own
     *
     * [--site-filter=<filter>]
     * : the sites to check, as `site list --filter` takes them
     *
     * ## EXIT STATUS
     *
     * * 0: every site the job covers was checked
     * * 1: a site was not reached or failed, the job was stopped,
     *   `--site-filter` is no filter of the sites or comes
     *   with `--all-sites`, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration check --all-sites
     *     wp mihratsiia migration check --site-filter='{"id":{"@in":[2,3]}}'
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options = new Options($assocArgs, $this->console);

        ($this->startAndPerform)(
            new CheckParameters(
                $this->siteFilterOption->sites(
                    $options,
                    ($this->sites)()->servedId(),
                ),
            ),
            StatusSummary::class,
            new CheckAnswerPrinter($this->console, $this->printer),
        );
    }
}
