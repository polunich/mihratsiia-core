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

namespace Polunich\Mihratsiia\Core\App\Presentation\RestApi;

use Override;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Localization\ContentLanguage;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Localization\LanguagePreferences;

/**
 * answers a request in the language it asks for,
 * among those wordpress has installed, so what the core words for the response,
 * why a site was not reached or a job stopped, reads in that language:
 * wordpress switches to its locale
 * (`switch_to_locale()`) for the rest of the request.
 *
 * `_locale=user`, which `wp.apiFetch` adds to every request,
 * asks for the locale of the user, as wordpress reads it;
 * it goes before `Accept-Language`,
 * which a browser sends whether or not the user chose a language.
 * without it `Accept-Language` decides:
 * the locale of the site comes first and answers a request that asks for none
 * or for none installed, as wordpress answers a request of its REST API.
 *
 * a locale is matched as the tag wordpress makes of it, `_` turned `-`
 * (`get_bloginfo('language')`), the one the screen asks for its user by;
 * the tag the response states is wordpress's own for the locale
 */
final readonly class WordPressContentLanguage implements ContentLanguage
{
    private const string ENGLISH = 'en_US';

    #[Override]
    public function negotiate(LanguagePreferences $preferences): string
    {
        $locale = self::asksForLocaleOfUser()
            ? get_user_locale()
            : self::acceptedLocale($preferences);

        if ($locale !== determine_locale()) {
            switch_to_locale($locale);
        }

        return get_bloginfo('language');
    }

    /**
     * the parameter is read where wordpress reads it (`determine_locale()`):
     * the library hands over the languages of `Accept-Language` alone
     */
    private static function asksForLocaleOfUser(): bool
    {
        // compared with one word, as wordpress compares it,
        // and it chooses the language of the response alone
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
        return 'user' === ($_GET['_locale'] ?? null);
    }

    private static function acceptedLocale(
        LanguagePreferences $preferences,
    ): string {
        $locales = array_values(
            array_unique(
                [get_locale(), self::ENGLISH, ...get_available_languages()],
            ),
        );
        $tags = array_map(
            static fn(string $locale): string => str_replace('_', '-', $locale),
            $locales,
        );
        $selected = array_search($preferences->select($tags), $tags, true);

        return false === $selected ? $locales[0] : $locales[$selected];
    }
}
