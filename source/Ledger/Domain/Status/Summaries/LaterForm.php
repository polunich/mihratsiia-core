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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries;

use DateTimeImmutable;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;

/**
 * a form of an extension, one registration of it,
 * that a check made since a change of the code of its owner keeps:
 * what that code registers since, as far as any check tells.
 * a site checked no later than the second of the change
 * that keeps the extension otherwise,
 * or not at all where every site should keep it,
 * may hold counts of the code as it was (`StaleChecks`)
 *
 * @internal
 */
final readonly class LaterForm
{
    public function __construct(
        public ExtensionId $extensionId,
        /**
         * the digest of the registration (`Registration::digest()`)
         */
        public string $digest,
        /**
         * when the code of the owner changed: the later of the moment
         * its main file was written and the moment it was activated
         * for the network
         */
        public DateTimeImmutable $changeTime,
        /**
         * whether every site should keep the form: its owner runs
         * on every site and it names a directory of site migrations
         */
        public bool $coversEverySite,
    ) {}
}
