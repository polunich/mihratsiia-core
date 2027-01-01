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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Extensions;

use Closure;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\HandOver\HandOverReport;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionArgument;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia migration hand-over`
 */
final readonly class HandOverExtension
{
    /**
     * @param Closure(): Sites $sites
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $sites,
        private Console $console,
        private ReportPrinter $reports,
        private ExtensionArgument $argument,
    ) {}

    /**
     * hands an extension id over to the code that registers it on this site
     *
     * the ledger keeps one owner to each extension id for the installation:
     * the plugin, must-use plugin or theme whose code first wrote its rows.
     * code that registers the id from another directory is refused
     * while that owner is installed,
     * two products sharing one id, and while it is gone,
     * until this command names the code active on this site its owner.
     * run it only once you know that code is the same product, moved:
     * the rows the owner applied become its own.
     * an id with no owner kept gets that code as its owner;
     * an id that already belongs to it is left as it is
     *
     * ## OPTIONS
     *
     * <extension>
     * : the extension id the plugin or theme registers
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * ## EXIT STATUS
     *
     * * 0: the id was handed over to the code on this site, or recorded
     *   as its own, or already belonged to it
     * * 1: no code on this site registers the id,
     *   its code is not installed, the owner kept is installed,
     *   the lock is held elsewhere,
     *   the site was not reached or failed, the job was stopped,
     *   or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp --url=example.org/ mihratsiia migration hand-over gallery
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options     = new Options($assocArgs, $this->console);
        $extensionId = $this->argument->id($args[0]);

        ($this->startAndPerform)(
            new HandOverParameters(
                ($this->sites)()->servedId(),
                $extensionId,
                new Limits($options->lockWaitSeconds()),
            ),
            HandOverReport::class,
            new HandOverAnswerPrinter(
                $extensionId,
                $this->console,
                $this->reports,
            ),
        );
    }
}
