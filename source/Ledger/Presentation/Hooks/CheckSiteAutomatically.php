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
 * since the last check or the code registers something else than it kept,
 * and once an hour by an event of WP-Cron, which reads the files
 * and the ledger as well. it applies nothing and starts no job.
 * a failure is logged, and the page or the other events go on
 */
final readonly class CheckSiteAutomatically
{
    public const string FILTER
        = 'mihratsiia_migration_checks_site_automatically';

    /**
     * the hook of the event of WP-Cron that checks the site
     */
    public const string CRON_HOOK = 'mihratsiia_migration_check_site';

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
        add_action(self::CRON_HOOK, [$this, 'check']);
        // fires for a page alone, before it is drawn: `admin_init` fires
        // for the requests of scripts too
        add_action('current_screen', [$this, 'checkChanged']);
    }

    /**
     * schedules the first check of the site, due at once,
     * where none is scheduled; called on each request, which it costs
     * no query, as wordpress loads its events with its options
     */
    public function schedule(): void
    {
        if (
            wp_installing()
            || false !== wp_next_scheduled(self::CRON_HOOK)
            || ! self::isOn()
        ) {
            return;
        }

        wp_schedule_single_event(time(), self::CRON_HOOK);
    }

    /**
     * checks the site and schedules the next check in an hour,
     * the shortest interval wordpress itself knows (`wp_get_schedules()`).
     * the event is single: a recurring one would fire on after the last plugin
     * or theme that bundles the core is gone,
     * and none of them is told to unschedule it as it is deactivated.
     * the next is scheduled before the check, so a check
     * that kills its process is tried again in an hour, not on the next request
     */
    public function check(): void
    {
        if (! self::isOn()) {
            return;
        }

        $next = wp_next_scheduled(self::CRON_HOOK);

        // an event ahead already goes on from here; one that is due
        // is this one, where what runs the events removes it afterwards
        if (false === $next || $next <= time()) {
            wp_schedule_single_event(
                time() + HOUR_IN_SECONDS,
                self::CRON_HOOK,
            );
        }

        $this->logFailure(fn() => ($this->renewCheck)()());
    }

    /**
     * checks the site where its code registers something else
     * than its last check kept
     */
    public function checkChanged(): void
    {
        if (! current_user_can('manage_options') || ! self::isOn()) {
            return;
        }

        $this->logFailure(fn() => ($this->renewCheck)()->ofChangedSite());
    }

    private static function isOn(): bool
    {
        /**
         * filters whether the core checks the site on its own, once its tables
         * are made: as an administrator of the site opens a page of the admin,
         * where the code registers something else than the last check kept,
         * and once an hour by the event `mihratsiia_migration_check_site`
         * of WP-Cron. a check applies nothing
         *
         * @param bool $checksSite false leaves the site to the checks
         *                         an operator starts
         */
        // the name is `FILTER`, which starts with `mihratsiia_`
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        return (bool) apply_filters(self::FILTER, true);
    }

    /**
     * @param Closure(): void $check
     */
    private function logFailure(Closure $check): void
    {
        try {
            $check();
        } catch (Throwable $exception) {
            $this->logger->error(
                'the automatic check of site {siteId} failed',
                [
                    'siteId'    => $this->siteId->value,
                    'exception' => $exception,
                ],
            );
        }
    }
}
