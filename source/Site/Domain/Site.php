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

namespace Polunich\Mihratsiia\Core\Site\Domain;

use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * one site of the installation with its address and the states wordpress keeps
 * of it that block its requests
 */
final readonly class Site
{
    public function __construct(
        public SiteId $id,
        public string $url,
        public bool $isArchived = false,
        public bool $isSpam = false,
        /**
         * whether the site is flagged for deletion, its tables still there,
         * or was never activated
         */
        public bool $isDeleted = false,
    ) {}

    /**
     * whether wordpress ends each request to the site before a plugin
     * answers it, unless a super admin sends it (`ms_site_check()`)
     */
    public function isBlocked(): bool
    {
        return $this->isArchived || $this->isSpam || $this->isDeleted;
    }
}
