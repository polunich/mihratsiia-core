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

namespace Polunich\Mihratsiia\Core\Shared\Domain\Sites;

/**
 * the sites of the installation, whichever network each is of;
 * a single site has one, its own. a process serves one site,
 * the one wordpress loaded it for with the plugins and the theme of that site.
 * code that switches the process to another site moves what wordpress reads
 * and writes, not the code loaded, so the site served stays
 */
interface Sites
{
    /**
     * the site this process serves, wherever code switched it to
     */
    public function ownId(): SiteId;

    /**
     * the other site code switched this process to,
     * null while the process is at its own
     */
    public function switchedId(): ?SiteId;

    public function exists(SiteId $siteId): bool;

    /**
     * runs the work at the site, then returns to the one the process was at,
     * where the work left the process switched too
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function switchTo(SiteId $siteId, callable $work): mixed;

    /**
     * runs the work at the site this process serves, wherever code switched it
     * to, then returns as `switchTo()` does
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function switchBack(callable $work): mixed;
}
