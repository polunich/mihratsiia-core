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

use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\RecordedExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registrations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;

/**
 * begins a reading of what the sites of the network register
 * (`NetworkRegistrations`).
 * a process that carries the whole code of its site
 * reads what that code registers (`ReadLoadedRegistrations`)
 * in place of what the last check of the site kept:
 * its own site is the one it need not trust a record of.
 * a process that carries a part of that code reads the record of its site
 * as it reads that of any other
 *
 * @internal
 */
final readonly class ReadNetworkRegistrations
{
    public function __construct(
        private Registrations $registrations,
        private RecordedExtensions $recordedExtensions,
        private ReadLoadedRegistrations $readLoadedRegistrations,
    ) {}

    /**
     * @param list<ExtensionId>|null $extensions the extensions to read of,
     *                                           null for every one
     *
     * @throws InvalidExtensionException when the code registers
     *                                   an extension wrongly, or extensions run
     *                                   after each other in a cycle
     * @throws ListenerFailedException when the code fails otherwise
     *                                 while it registers
     * @throws DatabaseException
     */
    public function __invoke(?array $extensions = null): NetworkRegistrations
    {
        return new NetworkRegistrations(
            $this->registrations,
            $this->recordedExtensions,
            ($this->readLoadedRegistrations)(),
            $extensions,
        );
    }
}
