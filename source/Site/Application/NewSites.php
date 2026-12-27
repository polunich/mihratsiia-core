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

namespace Polunich\Mihratsiia\Core\Site\Application;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * the site this process is creating, while it does:
 * no process of its own served it yet,
 * so this process serves its calls (`Serve`).
 * it is known to this process alone: any other finds the site created,
 * and leaves it to a process of the site, which loads its code
 *
 * @internal
 */
final class NewSites
{
    private ?SiteId $siteId = null;

    /**
     * does the work as this process creates the site
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function whileCreating(SiteId $siteId, callable $work): mixed
    {
        $before       = $this->siteId;
        $this->siteId = $siteId;

        try {
            return $work();
        } finally {
            $this->siteId = $before;
        }
    }

    /**
     * the site being created, null where this process creates none
     */
    public function siteId(): ?SiteId
    {
        return $this->siteId;
    }

    public function isCreating(SiteId $siteId): bool
    {
        return $this->siteId?->equals($siteId) ?? false;
    }
}
