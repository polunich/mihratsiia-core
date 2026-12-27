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

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Discovery;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\LoadedCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Presences;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Scan\Resolver;
use Polunich\Mihratsiia\Core\Migration\Domain\Files\Files;
use Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryGuard;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions\ActionDiscovery;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions\OptionPresences;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions\WordPressInstalledCode;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Extensions\WordPressLoadedCode;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Queries\WpdbQueryGuard;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Networks;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\Sites;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Database\Connection;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Installation\SiteOptions;
use wpdb;

/**
 * the objects of `Migration` for one process, each built once:
 * the registry holds the extensions of the code this process loaded,
 * so a second one would ask that code again
 */
final readonly class Composition
{
    public Files $files;

    public InstalledCode $installedCode;

    public LoadedCode $loadedCode;

    public Presences $presences;

    public QueryGuard $queryGuard;

    public Registry $registry;

    public Resolver $resolver;

    /**
     * @param wpdb $database the one the migrations write through
     * @param Connection $connection the one of the process,
     *                               over the same database
     * @param Networks $networks those of the installation,
     *                           as the process sees them
     * @param Sites $sites those of the installation,
     *                     the one the process serves among them
     * @param Discovery|null $discovery how the code of the process is asked
     *                                  for its extensions,
     *                                  null for the action of wordpress
     *                                  it registers on
     * @param LoadedCode $loadedCode how much of the code of its site
     *                               the process loaded
     */
    public function __construct(
        wpdb $database,
        Connection $connection,
        Networks $networks,
        Sites $sites,
        ?Discovery $discovery = null,
        LoadedCode $loadedCode = new WordPressLoadedCode(),
    ) {
        $this->files         = new LocalFiles();
        $this->installedCode = new WordPressInstalledCode();
        $this->loadedCode    = $loadedCode;
        $this->presences     = new OptionPresences(
            new SiteOptions($connection),
            $networks,
        );
        $this->queryGuard = new WpdbQueryGuard($database);
        $this->registry   = new Registry(
            $discovery ?? new ActionDiscovery($sites),
        );
        $this->resolver = new Resolver($this->registry);
    }

    /**
     * the actions wordpress fires once it stored other plugins
     * or another theme for the current site; asked before anything is composed
     *
     * @return list<string>
     */
    public static function siteChangeActions(): array
    {
        return OptionPresences::siteChangeActions();
    }

    /**
     * the actions wordpress fires once it stored other plugins
     * for every site of a network, each with the id of the network
     * as its last argument
     *
     * @return list<string>
     */
    public static function networkChangeActions(): array
    {
        return OptionPresences::networkChangeActions();
    }
}
