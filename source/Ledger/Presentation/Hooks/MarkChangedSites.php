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
use InvalidArgumentException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaries;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * marks the last check of a site stale as wordpress stores other plugins
 * or another theme for it, whoever changes them,
 * or completes an update of any:
 * the network then tells the counts of the site as old
 * before any process of the site runs.
 * the event that checks the current site becomes due (`CheckSchedule`),
 * in a process that loads the code anew;
 * that of any other site keeps its hour.
 * it checks nothing itself, and creates no table. a failure is logged,
 * and the change goes on
 */
final readonly class MarkChangedSites
{
    /**
     * the arguments `update_site_option_<option>` passes,
     * the most of the actions of a network
     */
    private const int ARGUMENT_COUNT = 4;

    /**
     * @param list<string> $siteActions the actions of a change
     *                                  of the current site
     * @param list<string> $networkActions the actions of a change
     *                                     of every site of a network,
     *                                     whose id is the last argument of each
     * @param Closure(): StatusSummaries $summaries
     * @param Closure(): Networks $networks
     */
    public function __construct(
        private array $siteActions,
        private array $networkActions,
        private CheckSchedule $schedule,
        private Closure $summaries,
        private Closure $networks,
        private LoggerInterface $logger,
    ) {}

    public function boot(): void
    {
        foreach ($this->siteActions as $action) {
            add_action($action, [$this, 'markSite'], 10, 0);
        }

        foreach ($this->networkActions as $action) {
            add_action($action, [$this, 'markEverySite'], 10, self::ARGUMENT_COUNT);
        }

        add_action('upgrader_process_complete', [$this, 'markUpdated'], 10, 2);
    }

    /**
     * the current site is the one the change is of, after a switch too:
     * wordpress stores the options of a site while it is the current one
     */
    public function markSite(): void
    {
        $siteId = get_current_blog_id();

        $this->schedule->makeDue();

        try {
            ($this->summaries)()->markChanged(new SiteId($siteId));
        } catch (Throwable $exception) {
            $this->logger->error(
                'could not mark the check of site {siteId} stale as its plugins or its theme changed',
                ['siteId' => $siteId, 'exception' => $exception],
            );
        }
    }

    /**
     * @param mixed ...$arguments what the action passes,
     *                            the id of the network last
     */
    public function markEverySite(mixed ...$arguments): void
    {
        $networkId = array_pop($arguments);

        $this->schedule->makeDue();

        try {
            ($this->summaries)()->markEveryChanged(self::networkId($networkId));
        } catch (Throwable $exception) {
            $this->logger->error(
                'could not mark the check of every site of network {networkId} stale as its plugins changed',
                ['networkId' => $networkId, 'exception' => $exception],
            );
        }
    }

    /**
     * marks every site of the installation, whose networks share
     * the directories of the plugins and the themes:
     * an update stores no option that names which of them a site runs.
     * a core or a translation that was updated brings no migration
     *
     * @param mixed $upgrader what wordpress updated with, passed first
     * @param mixed $update what it updated, by `type`
     */
    public function markUpdated(mixed $upgrader, mixed $update = null): void
    {
        $type = is_array($update) ? $update['type'] ?? null : null;

        if ('plugin' !== $type && 'theme' !== $type) {
            return;
        }

        $this->schedule->makeDue();

        try {
            foreach (($this->networks)()->ids() as $networkId) {
                ($this->summaries)()->markEveryChanged($networkId);
            }
        } catch (Throwable $exception) {
            $this->logger->error(
                'could not mark the check of every site stale as a plugin or a theme was updated',
                ['exception' => $exception],
            );
        }
    }

    /**
     * @throws InvalidArgumentException when it is no id of a network
     */
    private static function networkId(mixed $value): NetworkId
    {
        if (! is_int($value)) {
            throw new InvalidArgumentException(
                'the action passed no id of a network as its last argument',
            );
        }

        return new NetworkId($value);
    }
}
