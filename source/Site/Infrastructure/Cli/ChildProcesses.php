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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Site\Infrastructure\Cli;

use Override;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Json\Json;
use Polunich\Mihratsiia\Core\Site\Domain\Processes;
use Polunich\Mihratsiia\Core\Site\Domain\SentCall;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Domain\UnreachedException;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Wire\Codec;

/**
 * the processes of the other sites, reached as child processes of this WP-CLI:
 * each call starts `wp mihratsiia serve` (`ServeCommand`)
 * with `--url` of the site, writes the call to its standard input
 * and reads the answer from the last line of its standard output.
 * a site the network no longer has has no address,
 * and no process is started for it.
 * a child process needs no key:
 * whoever can start it can run any command of WP-CLI.
 * its wait is the operator's, so the call keeps its limits
 */
final readonly class ChildProcesses implements Processes
{
    /**
     * @param string $commandNamespace the namespace of WP-CLI `ServeCommand`
     *                                 is registered in
     */
    public function __construct(
        private Launcher $launcher,
        private SiteDirectory $directory,
        private string $commandNamespace,
        private Codec $codec,
    ) {}

    #[Override]
    public function serve(SentCall $sent): object
    {
        $siteId = $sent->siteId;
        $site   = $this->directory->load([$siteId])[$siteId->value] ?? null;

        if (null === $site) {
            throw UnreachedException::siteNotFound($siteId);
        }

        $url = $site->url;

        $launch = $this->launcher->launch(
            $url,
            [$this->commandNamespace, ServeCommand::NAME],
            Json::encode($this->codec->encodeCall($sent)),
        );
        $lines = array_values(
            array_filter(
                explode("\n", $launch->output),
                static fn(string $line): bool => '' !== trim($line),
            ),
        );
        $last   = [] === $lines ? '' : $lines[count($lines) - 1];
        $answer = Json::decodeIfValid($last);

        if (! Codec::isEnvelope($answer)) {
            throw UnreachedException::noAnswer($url, $launch->exitCode);
        }

        return $this->codec->answer($sent->call, $answer, $url);
    }
}
