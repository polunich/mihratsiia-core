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

namespace Polunich\Mihratsiia\Core\Site\Presentation\Cli;

use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Rows;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Presentation\Profile;

/**
 * the rows WP-CLI prints of sites: each attribute of the resource `sites`
 * of the REST API a field named in the case of WP-CLI, then the fields
 * each module adds, as it adds a relationship below a site
 *
 * @extends Rows<Site, SiteId>
 */
final readonly class SiteRows extends Rows
{
    public const array FIELDS = [
        'id'   => 'the id of the site, which `wp mihratsiia site get` takes',
        'name' => 'the name of the site',
        'url'  => 'the domain and the path of the site,'
            . ' which the global `--url` of WP-CLI takes',
        'admin_url' => 'the address of the site\'s own admin,'
            . ' ending in a slash, as WordPress gives it',
        'is_blocked' => '`yes` where WordPress blocks the site: it is'
            . ' archived, spam or deleted, and WordPress ends each request'
            . ' to it that no super admin sends. `--all-sites` leaves'
            . ' the site out; `--url` and `--site-filter` reach it',
        'is_archived' => '`yes` where the site is archived',
        'is_spam'     => '`yes` where the site is marked as spam',
        'is_deleted'  => '`yes` where the site is flagged for deletion,'
            . ' its tables still there, or was never activated',
    ];

    /**
     * @param list<Columns<SiteId>> $columns the fields each module adds
     */
    public function __construct(array $columns)
    {
        parent::__construct($columns);
    }

    /**
     * @param non-empty-list<Site> $items
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     url: string,
     *     admin_url: string,
     *     is_blocked: 'yes'|'no',
     *     is_archived: 'yes'|'no',
     *     is_spam: 'yes'|'no',
     *     is_deleted: 'yes'|'no',
     * }>
     */
    #[Override]
    protected function valuesOf(array $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $rows[] = [
                'id'          => $item->id->value,
                'name'        => Profile::name($item->id),
                'url'         => $item->url,
                'admin_url'   => Profile::adminUrl($item->id),
                'is_blocked'  => $item->isBlocked() ? 'yes' : 'no',
                'is_archived' => $item->isArchived ? 'yes' : 'no',
                'is_spam'     => $item->isSpam ? 'yes' : 'no',
                'is_deleted'  => $item->isDeleted ? 'yes' : 'no',
            ];
        }

        return $rows;
    }

    /**
     * @param Site $item
     */
    #[Override]
    protected function key(mixed $item): SiteId
    {
        return $item->id;
    }
}
