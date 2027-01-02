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

namespace Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks;

use Closure;
use Polunich\Mihratsiia\Core\Ledger\Application\Check\RenewCheck;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * checks the site with no operator asking for it,
 * so the counts of the network follow its code:
 * as an administrator of the site opens a page of the admin,
 * where the plugins or the theme changed
 * since the last check or the code registers something else than it kept.
 * a failure is logged, and the page goes on
 */
final readonly class CheckSiteAutomatically
{
    public const string FILTER
        = 'mihratsiia_migration_checks_site_automatically';

    /**
     * @param Closure(): RenewCheck $renewCheck
     * @param SiteId $siteId the site of this process, which the log names
     */
    public function __construct(
        private Closure $renewCheck,
        private SiteId $siteId,
        private LoggerInterface $logger,
    ) {}

    public function boot(): void
    {
        // fires for a page alone, before it is drawn: `admin_init` fires
        // for the requests of scripts too
        add_action('current_screen', [$this, 'check']);
    }

    public function check(): void
    {
        if (! current_user_can('manage_options') || ! self::isOn()) {
            return;
        }

        try {
            ($this->renewCheck)()();
        } catch (Throwable $exception) {
            $this->logger->error(
                'the automatic check of site {siteId} failed',
                ['siteId' => $this->siteId->value, 'exception' => $exception],
            );
        }
    }

    private static function isOn(): bool
    {
        /**
         * filters whether the core checks the site on its own,
         * as an administrator of the site opens a page of the admin:
         * where its plugins or its theme changed or were updated
         * since the last check, or its code registers something else
         * than that check kept. the check applies nothing,
         * and a site checks itself only once the tables of the core are made
         *
         * @param bool $checksSite false leaves every check to an operator.
         *                         it does not stop the migrations
         *                         the site applies automatically
         */
        // the name is `FILTER`, which starts with `mihratsiia_`
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        return (bool) apply_filters(self::FILTER, true);
    }
}
