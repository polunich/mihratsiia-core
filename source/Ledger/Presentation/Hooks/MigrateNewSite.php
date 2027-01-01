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
use Polunich\Mihratsiia\Core\Job\Application\Perform\StartAndPerform;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\ParametersTooLargeException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateParameters;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Events\ListenerFailedException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Origin;
use Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Filter;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Site\Application\NewSites;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use Throwable;
use WP_Site;

/**
 * applies to a new site, as part of creating it,
 * what the creating process loaded that covers the site:
 * the must-use and network plugins, and the theme where the site
 * starts on the same one. it runs on `wp_initialize_site`
 * after core created the site's tables at priority 10
 * (`ms-default-filters.php`), and is the one migrate run of a site whose code
 * the process may not have loaded (`NewSites`).
 * the migrate run is a job of the one site with the origin `automatic`,
 * performed in the creating process within its limits, which calls the site
 * once: what another process holding the lock or the time limit of a web
 * request leaves stays outstanding for an operator. a failure is logged,
 * and the site is created all the same. a site created for another network
 * is left to that one, whose plugins the process did not load
 */
final readonly class MigrateNewSite
{
    public const string FILTER = 'mihratsiia_migration_migrates_new_site';

    /**
     * @param Closure(): Registry $registry the extensions this process
     *                                      registered
     * @param Closure(): StartAndPerform $startAndPerform
     * @param Closure(): NewSites $newSites
     * @param Closure(): Networks $networks
     * @param Closure(): Limits $limits the limits of this process,
     *                                  as the site is created
     */
    public function __construct(
        private Closure $registry,
        private Closure $startAndPerform,
        private Closure $newSites,
        private Closure $networks,
        private Closure $limits,
        private LoggerInterface $logger,
    ) {}

    public function boot(): void
    {
        add_action('wp_initialize_site', [$this, 'migrate'], 20);
    }

    public function migrate(WP_Site $site): void
    {
        /**
         * filters whether the migrations a new site lacks are applied
         * as the site is created
         *
         * @param bool $migratesNewSite false leaves the new site
         *                              to an operator
         */
        // the name is `FILTER`, which starts with `mihratsiia_`
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        if (! (bool) apply_filters(self::FILTER, true)) {
            return;
        }

        $siteId = new SiteId((int) $site->blog_id);

        try {
            if (! ($this->networks)()->servesNetworkOf($siteId)) {
                return;
            }

            // with nothing registered there is nothing to apply,
            // and a migrate run would create the ledger
            if ([] === ($this->registry)()->extensions()) {
                return;
            }

            ($this->newSites)()->whileCreating(
                $siteId,
                fn() => $this->migrateCreated($siteId),
            );
        } catch (Throwable $exception) {
            $this->logger->error(
                'the migrate run on the new site {siteId} failed',
                ['siteId' => $siteId->value, 'exception' => $exception],
            );
        }
    }

    /**
     * @throws Explained
     * @throws ParametersTooLargeException
     * @throws DatabaseException
     * @throws LockUnavailableException
     * @throws ListenerFailedException
     */
    private function migrateCreated(SiteId $siteId): void
    {
        ($this->startAndPerform)()(
            new MigrateParameters(
                SiteFields::withId($siteId),
                callsSitesAgain: false,
            ),
            new Origin(
                EntryPoint::Automatic,
                get_current_user_id(),
                Trigger::NewSite,
            ),
            ($this->limits)(),
            static function (): void {},
        );
    }
}
