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
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\MigrateUnseenCode;
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\ReadUnseenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\Fingerprint;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallIsolation;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;

/**
 * applies what migrates automatically on the first web request
 * that brings code its site has not seen to (`MigrateUnseenCode`),
 * before the request does anything else with that code:
 * a page over tables of the release before would fail.
 * the request waits for it, within its limits, but for a batched migration:
 * only a page of the admin that an administrator opened waits for those.
 * a request to the REST API of the core applies nothing of itself:
 * it carries the command of an operator, or serves the run of one.
 * a failure is logged, and the request goes on
 */
final readonly class MigrateSiteAutomatically
{
    /**
     * @param Closure(): bool $isRequestToCore whether the request is one
     *                                         to the REST API of the core
     * @param Closure(): ReadUnseenCode $readUnseenCode
     * @param Closure(): MigrateUnseenCode $migrateUnseenCode
     * @param Closure(): CallIsolation $callIsolation
     * @param Closure(): Limits $limits the limits of this process
     * @param SiteId $siteId the site of this process, which the log names
     */
    public function __construct(
        private Closure $isRequestToCore,
        private Closure $readUnseenCode,
        private Closure $migrateUnseenCode,
        private Closure $callIsolation,
        private Closure $limits,
        private SiteId $siteId,
        private LoggerInterface $logger,
    ) {}

    /**
     * the first listener of `wp_loaded`: by then the plugins and the theme
     * have registered what a migration may use, as the types of posts,
     * and no request has been answered yet
     */
    public function boot(): void
    {
        add_action('wp_loaded', [$this, 'migrate'], PHP_INT_MIN);
    }

    public function migrate(): void
    {
        if (($this->isRequestToCore)()) {
            return;
        }

        $leavesBatched = ! self::isPageOfAdministrator();

        try {
            $code = ($this->readUnseenCode)()($leavesBatched);

            if (null !== $code) {
                $this->migrateApart($code, leavesBatched: $leavesBatched);
            }
        } catch (Throwable $exception) {
            $this->logger->error(
                'the automatic migrate run of site {siteId} failed',
                ['siteId' => $this->siteId->value, 'exception' => $exception],
            );
        }
    }

    /**
     * keeps the run and the request apart: what a migration prints
     * does not reach the page, and a migration finds nobody signed in,
     * as under WP-CLI, so what it stores does not depend on whose request
     * came first
     *
     * @throws InvalidExtensionException
     * @throws Explained
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function migrateApart(Fingerprint $code, bool $leavesBatched): void
    {
        $bufferCount = ob_get_level();

        // `exit` and a fatal error flush the buffer, which then gives nothing
        ob_start(static fn(): string => '');

        try {
            // begins before the user changes: with nobody signed in wordpress
            // takes the locale of the site for the one in use,
            // though the texts it loaded are in that of the user,
            // and would switch to none
            ($this->callIsolation)()->run(
                fn() => $this->migrateForNobody(
                    $code,
                    leavesBatched: $leavesBatched,
                ),
            );
        } finally {
            // a migration may leave buffers of its own open
            for ($level = ob_get_level(); $level > $bufferCount; --$level) {
                ob_end_clean();
            }
        }
    }

    /**
     * @throws InvalidExtensionException
     * @throws Explained
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function migrateForNobody(
        Fingerprint $code,
        bool $leavesBatched,
    ): void {
        $userId = get_current_user_id();

        wp_set_current_user(0);

        try {
            ($this->migrateUnseenCode)()(
                $code,
                $leavesBatched,
                $this->limits,
            );
        } finally {
            wp_set_current_user($userId);
        }
    }

    private static function isPageOfAdministrator(): bool
    {
        return is_admin()
            && ! wp_doing_ajax()
            && current_user_can('manage_options');
    }
}
