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
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetParameters;
use Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport;
use Polunich\Mihratsiia\Core\Ledger\Domain\Owners\Owners;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionArgument;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Console;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Options;

/**
 * `wp mihratsiia migration forget`
 */
final readonly class ForgetExtension
{
    /**
     * @param Closure(): Sites $sites
     * @param Closure(): Owners $owners the owners kept,
     *                                  read to name the one kept of the id
     *                                  before the command asks
     * @param Closure(): Networks $networks
     */
    public function __construct(
        private StartAndPerformJob $startAndPerform,
        private Closure $sites,
        private Closure $owners,
        private Closure $networks,
        private Console $console,
        private ReportPrinter $reports,
        private ExtensionArgument $argument,
    ) {}

    /**
     * forgets the rows and the owner the ledger keeps of an extension id
     *
     * drops the rows of each migration of the id on the network
     * and on every site of it, each with its outcome in the history.
     * once no other network keeps a row of the id, those of the installation
     * and the owner kept go too: the id is then free for any code.
     * its migrations run again wherever code registers it,
     * as for an id never seen.
     * the tables and the data the migrations wrote stay as they are.
     * run it once the plugin or theme is gone for good,
     * or its id is to go to another product: it is refused while code active
     * on this site registers the id, and while the owner kept is installed
     *
     * ## OPTIONS
     *
     * <extension>
     * : the extension id to forget
     *
     * [--wait=<seconds>]
     * : how long to wait for another process to let go of the lock
     * ---
     * default: 0
     * ---
     *
     * [--yes]
     * : answer yes to the confirmation
     *
     * ## EXIT STATUS
     *
     * * 0: the rows and the owner of the id were forgotten,
     *   there was nothing to forget, or the confirmation was declined
     * * 1: code on this site registers the id, the owner kept is installed,
     *   the lock is held elsewhere, the site was not reached or failed,
     *   the job was stopped, or the command could not start:
     *   the lines above tell why
     *
     * ## EXAMPLES
     *
     *     wp mihratsiia migration forget gallery
     *     wp mihratsiia migration forget gallery --yes
     *
     * @param list<string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $options     = new Options($assocArgs, $this->console);
        $extensionId = $this->argument->id($args[0]);

        $this->console->confirm(
            $this->question($extensionId),
            isConfirmed: $options->isConfirmed(),
        );

        ($this->startAndPerform)(
            new ForgetParameters(
                ($this->sites)()->servedId(),
                $extensionId,
                null,
                new Limits($options->lockWaitSeconds()),
            ),
            ForgetReport::class,
            new ForgetAnswerPrinter(
                $extensionId,
                $this->console,
                $this->reports,
            ),
        );
    }

    /**
     * names the id and the owner kept of it, which the forget drops
     * with its rows, and the network whose rows go where the installation
     * has others; a failure of the tables ends the command
     */
    private function question(ExtensionId $extensionId): string
    {
        try {
            $owner      = ($this->owners)()->load([$extensionId]);
            $networks   = ($this->networks)();
            $networkIds = $networks->ids();
        } catch (DatabaseException $exception) {
            $this->console->fail($exception->getMessage());
        }

        $owner = $owner[$extensionId->value] ?? null;

        if (count($networkIds) > 1) {
            return sprintf(
                'forget the rows extension "%s" has on network %d and, where no other network has any, those on the installation%s? its migrations run again wherever code registers it',
                $extensionId->value,
                $networks->servedId()->value,
                ForgetAnswerPrinter::ownerClause($owner, ''),
            );
        }

        return sprintf(
            'forget every row of extension "%s"%s? its migrations run again wherever code registers it',
            $extensionId->value,
            ForgetAnswerPrinter::ownerClause(
                $owner,
                ', which has no owner kept',
            ),
        );
    }
}
