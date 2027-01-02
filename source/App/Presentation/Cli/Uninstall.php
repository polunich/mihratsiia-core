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
use Polunich\Mihratsiia\Core\App\Application\UninstallTables;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Owners;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;

/**
 * `wp mihratsiia uninstall`
 */
final readonly class Uninstall
{
    /**
     * @param Closure(): UninstallTables $uninstallTables
     * @param Closure(): Owners $owners the owners kept,
     *                                  read to find the plugins and themes
     *                                  of the extensions `--extension` names
     * @param Closure(): Networks $networks those
     *                                      whose records the question counts
     */
    public function __construct(
        private Closure $uninstallTables,
        private Closure $owners,
        private Closure $networks,
        private ExtensionOption $extensionOption,
        private Console $console,
        private Printer $printer,
        private ReportPrinter $reports,
    ) {}

    /**
     * drops every table of the core, with what the ledger keeps
     *
     * drops the tables of the core, which every network
     * of the installation shares: the ledger of the migrations
     * of every plugin and theme, the history of the runs, the jobs
     * with what their seeds came to, and the versions of their schemas;
     * and removes the option `mihratsiia_seen_code` of each site.
     * the data the migrations and the seeds wrote stays as it is.
     * it is refused while a plugin, must-use plugin or theme
     * whose migrations the ledger keeps is installed,
     * other than those of the extensions `--extension` names:
     * its code would find the ledger empty and apply its migrations again.
     * an extension that migrates automatically refuses it though named,
     * as a visit to a site would apply its migrations again
     * before its code is gone: delete its plugin or theme first.
     * the order for the others is:
     * stop whatever runs `wp mihratsiia migration migrate` on a schedule,
     * run this command, then delete the plugins and themes it was told of.
     * the tables come back as soon as code of the core uses them again,
     * but not by the check a site makes on its own
     *
     * ## OPTIONS
     *
     * [--extension=<ids>]
     * : comma-separated extension ids of the code deleted next. default: none
     *
     * [--wait=<seconds>]
     * : how long to wait for the runs of every network to end
     * ---
     * default: 0
     * ---
     *
     * [--yes]
     * : answer yes to the confirmation
     *
     * ## EXIT STATUS
     *
     * * 0: the tables were dropped, or the confirmation was declined
     * * 1: an installed plugin or theme refused the drop, the lock is held
     *   elsewhere, or the command could not start: the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia uninstall
     *     wp mihratsiia uninstall --extension=gallery,bookmarks --yes
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options       = new Options($assocArgs, $this->console);
        $leavingOwners = $this->leavingOwners(
            $this->extensionOption->extensionIds($options) ?? [],
        );

        $this->console->confirm(
            $this->question(),
            isConfirmed: $options->isConfirmed(),
        );

        try {
            $report = ($this->uninstallTables)()(
                deletedOwners: [],
                leavingOwners: $leavingOwners,
                lockWaitSeconds: $options->lockWaitSeconds(),
            );
        } catch (
            LockHeldException
            |LockUnavailableException
            |DatabaseException $exception
        ) {
            $this->console->fail($this->printer->failure($exception));
        }

        foreach ($report->goneExtensionIds() as $extensionId) {
            $this->console->log(
                sprintf(
                    'extension "%s": its plugin or theme is gone, so it refuses nothing',
                    $extensionId,
                ),
            );
        }

        $this->reports->refusals($report->refusals());

        if (! $report->hasDroppedTables()) {
            $this->console->fail(
                'the tables were kept: delete those plugins and themes, or name the extensions that go next with --extension',
            );
        }

        $this->console->success('the tables of the core were dropped');
    }

    /**
     * the question that names how many networks lose their records,
     * where the installation has more than the one of the process
     */
    private function question(): string
    {
        try {
            $networkCount = count(($this->networks)()->ids());
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }

        if (1 === $networkCount) {
            return 'drop every table of the core, with what the ledger keeps of every plugin and theme?';
        }

        return sprintf(
            'drop every table of the core, with what the ledger keeps of every plugin and theme on each of the %d networks of the installation?',
            $networkCount,
        );
    }

    /**
     * the owners kept of the extensions named, each id with none kept
     * warned of: it exempts nothing, and the drop goes on without it
     *
     * @param list<ExtensionId> $extensionIds
     *
     * @return list<Owner>
     */
    private function leavingOwners(array $extensionIds): array
    {
        if ([] === $extensionIds) {
            return [];
        }

        try {
            $kept = ($this->owners)()->load($extensionIds);
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }

        $owners = [];

        foreach ($extensionIds as $extensionId) {
            $owner = $kept[$extensionId->value] ?? null;

            if (null === $owner) {
                $this->console->warning(
                    sprintf(
                        'extension "%s" has no owner kept, so it exempts nothing',
                        $extensionId->value,
                    ),
                );

                continue;
            }

            $owners[] = $owner;
        }

        return $owners;
    }
}
