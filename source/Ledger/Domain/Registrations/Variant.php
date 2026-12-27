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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * one registration of an extension with one fingerprint, as some sites
 * keep it alike (`Registrations::variants()`): the sites whose code
 * registers the extension alike and whose checks read the same about it
 *
 * @internal
 */
final readonly class Variant
{
    public function __construct(
        public ExtensionId $extensionId,
        /**
         * the digest of the registration (`Registration::digest()`)
         */
        public string $digest,
        public Fingerprint $fingerprint,
        /**
         * the lowest of the sites that keep it
         */
        public SiteId $lowestSiteId,
    ) {}
}
