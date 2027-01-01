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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Check;

use Polunich\Mihratsiia\Core\Ledger\Application\Registrations\ReadChangedSite;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * checks this process's own site with no operator asking for it.
 * it never creates the ledger: once an uninstall dropped the tables,
 * a page of the admin would otherwise bring them back while the plugins
 * that go next still stand
 *
 * @internal
 */
final readonly class RenewCheck
{
    public function __construct(
        private StatusSummaries $summaries,
        private ReadChangedSite $readChangedSite,
        private Check $check,
        private LoadedCode $loadedCode,
        private Sites $sites,
    ) {}

    /**
     * checks the site, whatever its last check kept
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(): void
    {
        if ($this->summaries->isCreated()) {
            ($this->check)();
        }
    }

    /**
     * checks the site where its plugins or its theme changed since its last
     * check, or its code registers something else than that check kept
     * (`ReadChangedSite`). a process that does not carry the whole code
     * of the site leaves it: its check would be kept nowhere
     *
     * @return bool whether it was checked
     *
     * @throws InvalidExtensionException
     * @throws ListenerFailedException
     * @throws DatabaseException
     */
    public function ofChangedSite(): bool
    {
        if (
            ! $this->summaries->isCreated()
            || ! $this->loadedCode->isWhole()
            || ! $this->hasSiteChanged()
        ) {
            return false;
        }

        ($this->check)();

        return true;
    }

    /**
     * @throws DatabaseException
     */
    private function hasSiteChanged(): bool
    {
        $siteId  = $this->sites->servedId();
        $summary = $this->summaries->load([$siteId])[$siteId->value] ?? null;

        return true === $summary?->hasSiteChanged
            || null !== ($this->readChangedSite)();
    }
}
