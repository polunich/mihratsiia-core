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
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * checks the site with no operator asking for it,
 * so the counts of the network follow its code:
 * as an administrator of the site opens a page of the admin,
 * where the plugins or the theme changed
 * since the last check or the code registers something else than it kept,
 * and by an event of WP-Cron (`CheckSchedule`), which reads the files
 * and the ledger as well, and first applies the migrations
 * of the extensions that migrate automatically (`MigrateSiteAutomatically`).
 * a page applies nothing, so nobody waits for a migration:
 * it makes the event due.
 * a failure is logged, and the page or the other events go on
 */
final readonly class CheckSiteAutomatically
{
    /**
     * @param Closure(): RenewCheck $renewCheck
     * @param SiteId $siteId the site of this process, which the log names
     */
    public function __construct(
        private CheckSchedule $schedule,
        private MigrateSiteAutomatically $migrateSite,
        private Closure $renewCheck,
        private SiteId $siteId,
        private LoggerInterface $logger,
    ) {}

    public function boot(): void
    {
        add_action(CheckSchedule::HOOK, [$this, 'check']);
        // fires for a page alone, before it is drawn: `admin_init` fires
        // for the requests of scripts too
        add_action('current_screen', [$this, 'checkChanged']);
    }

    /**
     * applies what the site applies automatically and checks it.
     * the next event is scheduled before that, so a migration or a check
     * that kills its process is not tried again on the next request
     */
    public function check(): void
    {
        if (! $this->schedule->isOn()) {
            return;
        }

        $this->schedule->scheduleNext();

        $report = $this->migrated();

        // a run checks its site as it ends
        if (null === $report) {
            $this->renew();
        } elseif (! $report->isComplete() && $report->hasProgressed()) {
            $this->schedule->makeDue();
        }
    }

    /**
     * checks the site where its code registers something else
     * than its last check kept, and has the event apply
     * what the code that changed brought
     */
    public function checkChanged(): void
    {
        if (! current_user_can('manage_options') || ! $this->schedule->isOn()) {
            return;
        }

        try {
            if (($this->renewCheck)()->ofChangedSite()) {
                $this->schedule->makeDue();
            }
        } catch (Throwable $exception) {
            $this->logFailedCheck($exception);
        }
    }

    /**
     * what the automatic migrate run of the site came to,
     * null where none ran or it failed, which is logged
     */
    private function migrated(): ?MigrateReport
    {
        try {
            return ($this->migrateSite)();
        } catch (Throwable $exception) {
            $this->logger->error(
                'the automatic migrate run of site {siteId} failed',
                [
                    'siteId'    => $this->siteId->value,
                    'exception' => $exception,
                ],
            );

            return null;
        }
    }

    private function renew(): void
    {
        try {
            ($this->renewCheck)()();
        } catch (Throwable $exception) {
            $this->logFailedCheck($exception);
        }
    }

    private function logFailedCheck(Throwable $exception): void
    {
        $this->logger->error(
            'the automatic check of site {siteId} failed',
            ['siteId' => $this->siteId->value, 'exception' => $exception],
        );
    }
}
