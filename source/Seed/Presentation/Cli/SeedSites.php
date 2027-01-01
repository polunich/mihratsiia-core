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
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\RequireExtensions;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\RefusalPrinter;
use Polunich\Mihratsiia\Core\Seed\Application\Run\PrepareSeedRun;
use Polunich\Mihratsiia\Core\Seed\Domain\Environment;
use Polunich\Mihratsiia\Core\Seed\Domain\Identity\SeedName;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\ProductionNotConfirmedException;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedParameters;
use Polunich\Mihratsiia\Core\Seed\Domain\Job\SeedReport;
use Polunich\Mihratsiia\Core\Seed\Domain\Selection\SeedSelection;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;

/**
 * `wp mihratsiia seed run`
 */
final readonly class SeedSites
{
    /**
     * @param Closure(): Sites $sites
     * @param Closure(): PrepareSeedRun $prepareSeedRun
     * @param Closure(): Environment $environment
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private RequireExtensions $requireExtensions,
        private Closure $prepareSeedRun,
        private Closure $environment,
        private Closure $sites,
        private SiteFilterOption $siteFilterOption,
        private ExtensionOption $extensionOption,
        private Console $console,
        private Printer $printer,
        private RefusalPrinter $refusals,
    ) {}

    /**
     * fills the tables of plugins and themes with the data of their seeds
     *
     * runs the seeds of the installation, of the network and of each site
     * covered, in that order, each from its start: a seed is written to be safe
     * to repeat. one that fails stops its plugin or theme and those that run
     * after it, and the others go on. a plugin or theme with migrations
     * to apply, or one it builds on, is refused: migrate it first
     *
     * asks before it writes where the environment of WordPress
     * is `production`, the default where `WP_ENVIRONMENT_TYPE` is not set
     *
     * a call of a site that reaches `--time-limit` starts no further seed
     * and pauses a batched one after its step; the job calls the site again,
     * as long as each call runs a seed or takes a batched one a step further.
     * a line names each site called, unless it is this one alone
     *
     * ## OPTIONS
     *
     * [--extension=<ids>]
     * : comma-separated extension ids. default: every one the site registers
     *
     * [--seed=<name>]
     * : the one seed to run, by file name without `.php`, of `--extension`
     *
     * [--all-sites]
     * : seed every site that is not blocked, each in its own process
     *
     * [--site-filter=<filter>]
     * : the sites to seed, as `site list --filter` takes them
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * [--time-limit=<seconds>]
     * : in one call of a site, start no seed past this many seconds
     *
     * [--yes]
     * : answer yes to the question asked on production
     *
     * ## EXIT STATUS
     *
     * * 0: every site the job covers ran its seeds, or the question
     *   was not answered with yes and nothing ran
     * * 1: a seed failed, a plugin or theme was refused, the lock is held
     *   elsewhere, a site was not reached or failed, a call of a site reached
     *   the time limit before it ran a seed or took a batched one
     *   a step further, the job was stopped, an extension `--extension` names
     *   runs on none of the sites covered, `--seed` breaks its rule
     *   or comes without the one extension it is of,
     *   `--site-filter` is no filter of the sites or comes
     *   with `--all-sites`, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia seed run
     *     wp mihratsiia seed run --extension=shop --seed=orders
     *     wp mihratsiia seed run --all-sites --yes
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options    = new Options($assocArgs, $this->console);
        $selection  = $this->selection($options);
        $siteFilter = $this->siteFilterOption->sites(
            $options,
            ($this->sites)()->servedId(),
        );

        ($this->requireExtensions)(
            $selection->extensions,
            SiteFields::covered($siteFilter),
            PrepareSeedRun::REQUIREMENT,
        );

        if (($this->environment)()->isProduction()) {
            $this->console->confirm(
                'the environment of this WordPress is production: write the data of the seeds into its database?',
                isConfirmed: $options->isConfirmed(),
            );
        }

        ($this->startAndPerform)(
            $this->parameters($siteFilter, $selection, $options),
            SeedReport::class,
            new SeedAnswerPrinter($this->console, $this->printer, $this->refusals),
        );
    }

    /**
     * the seeds the options name;
     * the command fails where the name of the one seed breaks its rule
     * or comes without the one extension it is of
     */
    private function selection(Options $options): SeedSelection
    {
        $extensionIds = $this->extensionOption->extensionIds($options);
        $seedName     = $options->text('seed');

        try {
            return new SeedSelection(
                $extensionIds,
                null === $seedName ? null : new SeedName($seedName),
            );
        } catch (InvalidArgumentException $exception) {
            $this->console->fail($exception->getMessage());
        }
    }

    /**
     * the run over the sites the options name, on production confirmed before,
     * a failure to prepare it ending the command
     */
    private function parameters(
        ?Filter $siteFilter,
        SeedSelection $selection,
        Options $options,
    ): SeedParameters {
        try {
            return ($this->prepareSeedRun)()(
                $siteFilter,
                $selection,
                $options->limits(),
                isProductionConfirmed: true,
            );
        } catch (
            ProductionNotConfirmedException
            |InvalidExtensionException
            |ListenerFailedException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }
    }
}
