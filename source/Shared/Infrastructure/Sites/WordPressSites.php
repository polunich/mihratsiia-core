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

namespace Polunich\Mihratsiia\Core\Shared\Infrastructure\Sites;

use InvalidArgumentException;
use Override;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;

/**
 * the sites as wordpress keeps them. `switch_to_blog()` moves `$wpdb`'s prefix
 * and the object cache, not the code: the work of a switch runs
 * with the plugins and the theme this process loaded
 */
final readonly class WordPressSites implements Sites
{
    /**
     * @param SiteId $ownId the site wordpress loaded the process for:
     *                      that of the request,
     *                      or the one WP-CLI's `--url` names
     */
    public function __construct(
        private SiteId $ownId,
    ) {}

    #[Override]
    public function ownId(): SiteId
    {
        return $this->ownId;
    }

    #[Override]
    public function switchedId(): ?SiteId
    {
        $siteId = new SiteId(get_current_blog_id());

        return $siteId->equals($this->ownId) ? null : $siteId;
    }

    #[Override]
    public function exists(SiteId $siteId): bool
    {
        if (! is_multisite()) {
            return $this->ownId->equals($siteId);
        }

        return null !== get_site($siteId->value);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    #[Override]
    public function switchTo(SiteId $siteId, callable $work): mixed
    {
        if (! is_multisite()) {
            if (! $this->ownId->equals($siteId)) {
                throw new InvalidArgumentException(
                    sprintf('a single site has no site %d', $siteId->value),
                );
            }

            return $work();
        }

        $switchCount = self::switchCount();

        switch_to_blog($siteId->value);

        try {
            return $work();
        } finally {
            self::restore($switchCount);
        }
    }

    /**
     * a process at its own site is not switched: `ms_is_switched()`
     * tells code of wordpress and of the plugins to leave work undone
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    #[Override]
    public function switchBack(callable $work): mixed
    {
        if (null !== $this->switchedId()) {
            return $this->switchTo($this->ownId, $work);
        }

        $switchCount = self::switchCount();

        try {
            return $work();
        } finally {
            self::restore($switchCount);
        }
    }

    /**
     * how many switches `restore_current_blog()` has to undo
     */
    private static function switchCount(): int
    {
        $switched = $GLOBALS['_wp_switched_stack'] ?? [];

        return is_array($switched) ? count($switched) : 0;
    }

    /**
     * undoes the switches past the count, those work left open among them
     */
    private static function restore(int $switchCount): void
    {
        while (self::switchCount() > $switchCount) {
            restore_current_blog();
        }
    }
}
