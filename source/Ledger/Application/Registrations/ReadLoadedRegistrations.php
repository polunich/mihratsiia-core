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

namespace Polunich\Mihratsiia\Core\Ledger\Application\Registrations;

use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\Baselines;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * reads what the code of this process registers for its site
 * (`LoadedRegistrations`). it lists no directory and reads no file
 * of a migration, but asks the author's code of a baseline that still stands
 * in for ledger rows
 *
 * @internal
 */
final readonly class ReadLoadedRegistrations
{
    public function __construct(
        private Registry $registry,
        private Baselines $baselines,
        private ReadRegistrations $readRegistrations,
        private LoadedCode $loadedCode,
        private Sites $sites,
    ) {}

    /**
     * @return LoadedRegistrations|null null where the process carries a part
     *                                  of the code of its site alone
     *                                  (`LoadedCode`), which tells nothing
     *                                  of the rest
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(): ?LoadedRegistrations
    {
        return $this->loadedCode->isWhole() ? $this->ofProcess() : null;
    }

    /**
     * what the process registers, be it a part of the code of its site:
     * all that work served in this process finds
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function ofProcess(): LoadedRegistrations
    {
        $siteId     = $this->sites->servedId();
        $extensions = [];

        foreach ($this->registry->extensions() as $extension) {
            $extensions[$extension->id->value] = $extension;
        }

        $registrations = [];
        $registered    = $this->readRegistrations->registered(
            $siteId,
            $extensions,
            $this->baselines->pendingOf($extensions),
        );

        foreach ($registered as $registration) {
            $registrations[$registration->extensionId->value] = $registration;
        }

        return new LoadedRegistrations($siteId, $registrations);
    }
}
