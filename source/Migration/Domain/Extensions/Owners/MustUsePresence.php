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

namespace Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * a must-use plugin:
 * wordpress loads every one of them on every site, unconditionally
 */
final readonly class MustUsePresence implements Presence
{
    public function __construct(
        public string $pluginFile,
    ) {}

    #[Override]
    public function covers(SiteId $siteId, Presences $presences): bool
    {
        return true;
    }

    #[Override]
    public function loadOrder(): int
    {
        return 0;
    }

    #[Override]
    public function ownerKind(): OwnerKind
    {
        return OwnerKind::MustUsePlugin;
    }

    #[Override]
    public function path(): string
    {
        return $this->pluginFile;
    }
}
