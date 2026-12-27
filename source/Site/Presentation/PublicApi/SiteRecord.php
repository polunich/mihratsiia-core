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

namespace Polunich\Mihratsiia\Core\Site\Presentation\PublicApi;

use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Presentation\Profile;

/**
 * a site of the network, read once, as the sites list of the REST API
 * and `wp mihratsiia site list` show it; what a module keeps of a site
 * is read from that module by the id of the site
 *
 * @api
 */
final readonly class SiteRecord
{
    /**
     * @param string $url the domain and the path of the site
     * @param string $adminUrl the address of the site's own admin,
     *                         ending in a slash, as wordpress gives it
     * @param bool $isBlocked whether wordpress blocks the site: it is archived,
     *                        spam or deleted, and wordpress ends each request
     *                        to it that no super admin sends.
     *                        a job without a filter leaves the site out
     * @param bool $isDeleted whether the site is flagged for deletion,
     *                        its tables still there, or was never activated
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $url,
        public string $adminUrl,
        public bool $isBlocked,
        public bool $isArchived,
        public bool $isSpam,
        public bool $isDeleted,
    ) {}

    /**
     * @internal
     */
    public static function of(Site $site): self
    {
        return new self(
            $site->id->value,
            Profile::name($site->id),
            $site->url,
            Profile::adminUrl($site->id),
            isBlocked: $site->isBlocked(),
            isArchived: $site->isArchived,
            isSpam: $site->isSpam,
            isDeleted: $site->isDeleted,
        );
    }
}
