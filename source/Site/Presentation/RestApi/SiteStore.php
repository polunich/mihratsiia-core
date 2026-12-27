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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Site\Presentation\RestApi;

use LogicException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\RequestQuery;
use Polunich\Mihratsiia\Core\Site\Domain\Site;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Polunich\Mihratsiia\Core\Site\Presentation\Profile;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionQuery;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\CollectionReader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\LoadRequest;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\ResourceLoader;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Store\Slice;

/**
 * every site of the network with what a process of it found
 * when it last checked it: the filter, the sort and the window
 * of the request become a query of sites (`SiteDirectory`),
 * which the database answers, so a page of sites reads that page and no more.
 * the address filter matches the domain and the path,
 * the columns `WP_Site_Query` searches by default.
 * the directory reads its own rows, so the rows core keeps of the sites
 * read are put in its cache at once, as `get_sites()` does,
 * rather than read one by one where the name of each is shown
 *
 * @internal
 *
 * @implements CollectionReader<Site>
 * @implements ResourceLoader<Site>
 */
final readonly class SiteStore implements CollectionReader, ResourceLoader
{
    public function __construct(
        private SiteDirectory $directory,
        private Fields $fields,
    ) {}

    /**
     * @throws DatabaseException
     * @throws LogicException when the library passes a field the sites
     *                        do not open
     */
    #[Override]
    public function read(CollectionQuery $query): Slice
    {
        $sites = $this->directory->find(
            RequestQuery::of($query, $this->fields),
        );

        return new Slice(Profile::primed($sites->items), $sites->totalCount);
    }

    /**
     * an id below the first site id, which the digits of the route allow,
     * names no site
     *
     * @throws DatabaseException
     */
    #[Override]
    public function load(LoadRequest $request): array
    {
        $values  = array_map('intval', $request->ids);
        $siteIds = array_map(
            static fn(int $value): SiteId => new SiteId($value),
            array_values(
                array_filter(
                    $values,
                    static fn(int $value): bool => $value >= SiteId::MINIMUM,
                ),
            ),
        );
        $loaded = $this->directory->load($siteIds);

        Profile::primed(array_values($loaded));

        return array_map(
            static fn(int $value): ?Site => $loaded[$value] ?? null,
            $values,
        );
    }
}
