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

namespace Polunich\Mihratsiia\Core\Ledger\Infrastructure;

use Override;
use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\SeenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\AutomaticMigration\SeenFingerprints;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\CoreTables;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Fragment;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Row;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation\SiteOptions;

/**
 * the code a site has seen to, in an option of the site: wordpress loads it
 * with the others of the site, so reading it takes no query of its own
 *
 * @internal
 */
final readonly class OptionSeenCode implements SeenCode
{
    public const string NAME = 'mihratsiia_seen_code';

    public function __construct(
        private Sites $sites,
        private SiteOptions $siteOptions,
        private Connection $connection,
        private CoreTables $coreTables,
    ) {}

    #[Override]
    public function fingerprints(): SeenFingerprints
    {
        return $this->sites->switchBack(
            static fn(): SeenFingerprints
                => self::decode(get_option(self::NAME)),
        );
    }

    /**
     * past the cache of the options, which the process filled as it began
     */
    #[Override]
    public function storedFingerprints(): SeenFingerprints
    {
        $siteId = $this->sites->servedId();
        $values = $this->siteOptions->values([$siteId], [self::NAME]);

        return self::decode($values[$siteId->value][self::NAME] ?? null);
    }

    #[Override]
    public function keep(SeenFingerprints $fingerprints): void
    {
        $this->sites->switchBack(static fn() => self::store($fingerprints));
    }

    #[Override]
    public function forget(): void
    {
        $this->sites->switchBack(
            static fn(): bool => delete_option(self::NAME),
        );
    }

    /**
     * removes the option of every site of the installation that holds it,
     * through wordpress, whose cache would go on giving it otherwise
     *
     * @throws DatabaseException
     */
    public function removeEverywhere(): void
    {
        $holders = array_keys(
            $this->siteOptions->values($this->siteIds(), [self::NAME]),
        );

        foreach ($holders as $siteId) {
            $this->sites->switchTo(
                new SiteId($siteId),
                static fn(): bool => delete_option(self::NAME),
            );
        }
    }

    /**
     * @return list<SiteId> every site of every network
     *
     * @throws DatabaseException
     */
    private function siteIds(): array
    {
        $table = $this->coreTables->sites();

        if (null === $table) {
            return [$this->sites->servedId()];
        }

        return array_map(
            static fn(Row $row): SiteId => new SiteId($row->integer('blog_id')),
            $this->connection->rows($this->connection->prepare(
                new Fragment('SELECT `blog_id` FROM %i', [$table]),
            )),
        );
    }

    /**
     * `update_option()` leaves the cache as it is where the database holds
     * the value already. a persistent cache may hold an older one then:
     * wordpress keeps the options there as one entry, and of two requests
     * that write it at once, one puts back what it had read.
     * without the entry the next request reads the database
     */
    private static function store(SeenFingerprints $fingerprints): void
    {
        $isChanged = update_option(
            self::NAME,
            $fingerprints->times,
            autoload: true,
        );

        if (! $isChanged) {
            wp_cache_delete('alloptions', 'options');
        }
    }

    /**
     * other code may write the option too:
     * an item that is no fingerprint with its time is passed over
     */
    private static function decode(mixed $value): SeenFingerprints
    {
        $times = [];

        foreach ((array) $value as $fingerprint => $time) {
            if (is_string($fingerprint) && is_int($time)) {
                $times[$fingerprint] = $time;
            }
        }

        return new SeenFingerprints($times);
    }
}
