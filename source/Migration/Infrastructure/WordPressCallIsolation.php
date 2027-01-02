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

namespace Polunich\Mihratsiia\Core\Migration\Infrastructure;

use Override;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallIsolation;

/**
 * wordpress filters HTML as it is stored by filters it adds
 * whenever it sets a user who may not store any HTML,
 * and WP-CLI without a user takes out a part of them.
 * the call runs without them, and the request gets back those it had
 *
 * @internal
 */
final readonly class WordPressCallIsolation implements CallIsolation
{
    private const string ENGLISH = 'en_US';

    /**
     * each hook with a callback that filters HTML for the rights of a user
     *
     * @var list<array{string, string}>
     */
    private const array HTML_FILTERS = [
        ['title_save_pre', 'wp_filter_kses'],
        ['content_save_pre', 'wp_strip_custom_css_from_blocks'],
        ['content_save_pre', 'wp_filter_global_styles_post'],
        ['content_save_pre', 'wp_filter_post_kses'],
        ['content_filtered_save_pre', 'wp_strip_custom_css_from_blocks'],
        ['content_filtered_save_pre', 'wp_filter_global_styles_post'],
        ['content_filtered_save_pre', 'wp_filter_post_kses'],
        ['excerpt_save_pre', 'wp_filter_post_kses'],
        ['pre_comment_content', 'wp_filter_kses'],
        ['pre_comment_content', 'wp_filter_post_kses'],
        ['sanitize_post_meta_footnotes', '_wp_filter_post_meta_footnotes'],
    ];

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    #[Override]
    public function run(callable $call): mixed
    {
        $filters     = self::removeHtmlFilters();
        $switchCount = self::switchCount();

        try {
            self::switchToLocaleOfSite();

            return $call();
        } finally {
            self::restoreLocale($switchCount);

            // those of a user the call set
            self::removeHtmlFilters();
            self::addFilters($filters);
        }
    }

    /**
     * @return list<array{string, callable-string, int}> those that were there,
     *                                                   with their priority
     */
    private static function removeHtmlFilters(): array
    {
        $removed = [];

        foreach (self::HTML_FILTERS as [$hook, $callback]) {
            $priority = has_filter($hook, $callback);

            if (is_int($priority)) {
                remove_filter($hook, $callback, $priority);

                $removed[] = [$hook, $callback, $priority];
            }
        }

        return $removed;
    }

    /**
     * @param list<array{string, callable-string, int}> $filters
     */
    private static function addFilters(array $filters): void
    {
        foreach ($filters as [$hook, $callback, $priority]) {
            add_filter($hook, $callback, $priority);
        }
    }

    /**
     * wordpress switches to no locale whose language pack is missing,
     * and the site itself shows english there
     */
    private static function switchToLocaleOfSite(): void
    {
        $locale = self::localeOfSite();

        if (determine_locale() !== $locale && ! switch_to_locale($locale)) {
            switch_to_locale(self::ENGLISH);
        }
    }

    /**
     * the setting, and not `get_locale()`: that one answers
     * for the site the process loaded, as the filters of this request have it
     */
    private static function localeOfSite(): string
    {
        // without the `false` a request to the REST API is told `en_US`,
        // the default wordpress registers there, where the site has no setting
        $locale = get_option('WPLANG', false);

        if (false === $locale && is_multisite()) {
            $locale = get_site_option('WPLANG');
        }

        return is_string($locale) && '' !== $locale ? $locale : self::ENGLISH;
    }

    /**
     * undoes the switches past the count, those the call left open among them
     */
    private static function restoreLocale(int $switchCount): void
    {
        while (self::switchCount() > $switchCount) {
            if (false === restore_previous_locale()) {
                return;
            }
        }
    }

    /**
     * how many switches of locale `restore_previous_locale()` has to undo
     */
    private static function switchCount(): int
    {
        return did_action('switch_locale')
            - did_action('restore_previous_locale');
    }
}
