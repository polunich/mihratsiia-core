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

use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Registration;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the code a process loaded registers for its site.
 * where that is the whole code of the site (`LoadedCode`),
 * it is what a check of the site would keep were it run
 * as the process answers
 *
 * @internal
 */
final readonly class LoadedRegistrations
{
    /**
     * @param array<array-key, Registration> $registrations by extension id
     */
    public function __construct(
        public SiteId $siteId,
        public array $registrations,
    ) {}
}
