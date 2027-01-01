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

/**
 * when the current site checks itself with no operator asking for it:
 * the event of WP-Cron that does it, and the filter that keeps it
 * from being scheduled. the event is single: a recurring one would fire on
 * after the last plugin or theme that bundles the core is gone,
 * and none of them is told to unschedule it as it is deactivated
 */
final readonly class CheckSchedule
{
    public const string FILTER
        = 'mihratsiia_migration_checks_site_automatically';

    /**
     * the hook of the event
     */
    public const string HOOK = 'mihratsiia_migration_check_site';

    /**
     * whether the site checks itself at all
     */
    public function isOn(): bool
    {
        /**
         * filters whether the core checks the site on its own:
         * once an hour by the WP-Cron event `mihratsiia_migration_check_site`,
         * soon after its plugins or its theme changed or were updated,
         * and as an administrator of the site opens a page of the admin,
         * where the code registers something else than the last check kept.
         * the event applies the migrations of the extensions that migrate
         * automatically (`Extension::withAutomaticMigration()`), and those
         * alone; the check of a page applies nothing.
         * without such an extension a site checks itself
         * only once the tables of the core are made
         *
         * @param bool $checksSite false leaves the site to the checks and
         *                         the migrate runs an operator starts
         */
        // the name is `FILTER`, which starts with `mihratsiia_`
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        return (bool) apply_filters(self::FILTER, true);
    }

    /**
     * schedules the first check of the site, due at once,
     * where none is scheduled; called on each request, which it costs
     * no query, as wordpress loads its events with its options
     */
    public function scheduleFirst(): void
    {
        if (
            wp_installing()
            || false !== wp_next_scheduled(self::HOOK)
            || ! $this->isOn()
        ) {
            return;
        }

        wp_schedule_single_event(time(), self::HOOK);
    }

    /**
     * schedules the check after the one that fires, in an hour,
     * the shortest interval wordpress itself knows (`wp_get_schedules()`)
     */
    public function scheduleNext(): void
    {
        // 0 where none is scheduled
        $next = (int) wp_next_scheduled(self::HOOK);

        // an event ahead is the next check already.
        // one that is due is the event of this check,
        // where its runner removes it only afterwards
        if ($next <= time()) {
            wp_schedule_single_event(time() + HOUR_IN_SECONDS, self::HOOK);
        }
    }

    /**
     * makes the next check due at once, in a process of its own:
     * one that loads the code as it is after the change the caller tells of
     */
    public function makeDue(): void
    {
        if (wp_installing() || ! $this->isOn()) {
            return;
        }

        // wordpress drops an event within ten minutes of another one
        // of its hook
        wp_clear_scheduled_hook(self::HOOK);
        wp_schedule_single_event(time(), self::HOOK);
    }
}
