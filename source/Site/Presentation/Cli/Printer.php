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

use Closure;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Domain\SiteDirectory;
use Throwable;

/**
 * the lines the commands print of the core's values, in english,
 * as every other line of the commands and of WP-CLI itself
 */
final readonly class Printer
{
    /**
     * @param Closure(): SiteDirectory $siteDirectory the sites
     *                                                with their addresses
     * @param Closure(Reason): string $wording the words of every reason
     *                                         the commands print
     */
    public function __construct(
        private Closure $siteDirectory,
        private Closure $wording,
    ) {}

    /**
     * a reason in english, whatever the locale of the site: wordpress
     * translates the wording to the locale it switches to and back from,
     * english being one it always has
     */
    public function reason(Reason $reason): string
    {
        $isSwitched = switch_to_locale('en_US');

        try {
            return ($this->wording)($reason);
        } finally {
            if ($isSwitched) {
                restore_previous_locale();
            }
        }
    }

    /**
     * why the work of a command failed: the words of the reason
     * where the core explains one, what was thrown for any other failure
     */
    public function failure(Throwable $exception): string
    {
        return $exception instanceof Explained
            ? $this->reason($exception->reason)
            : $exception->getMessage();
    }

    /**
     * the address of a site as `addresses()` gives it
     *
     * @throws DatabaseException
     */
    public function address(SiteId $siteId): string
    {
        return $this->addresses([$siteId])[$siteId->value];
    }

    /**
     * the address of each site as WP-CLI's `--url` takes it,
     * its label where it no longer exists, read in one query
     *
     * @param list<SiteId> $siteIds
     *
     * @return array<int, string> by the id of the site
     *
     * @throws DatabaseException
     */
    public function addresses(array $siteIds): array
    {
        $sites     = ($this->siteDirectory)()->load($siteIds);
        $addresses = [];

        foreach ($siteIds as $siteId) {
            $addresses[$siteId->value] = $sites[$siteId->value]->url
                ?? sprintf('site %d', $siteId->value);
        }

        return $addresses;
    }
}
