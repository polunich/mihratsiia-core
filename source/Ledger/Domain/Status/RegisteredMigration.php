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

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Status;

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * where one migration stands on one target, with the site whose code
 * registers its extension: the site itself for a migration of a site,
 * and one of those that register it for a migration above the sites
 *
 * @internal
 */
final readonly class RegisteredMigration
{
    public function __construct(
        public StatusEntry $entry,
        public SiteId $registeringSiteId,
    ) {}

    /**
     * what the status of one site tells, each migration registered by the code
     * of that site
     *
     * @return Closure(StatusEntry): self
     */
    public static function by(SiteId $siteId): Closure
    {
        return static fn(StatusEntry $entry): self => new self($entry, $siteId);
    }
}
