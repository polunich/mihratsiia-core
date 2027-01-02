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

namespace Polunich\Mihratsiia\Core;

use InvalidArgumentException;
use Polunich\Mihratsiia\Core\App\Domain\UninstallReport;
use Polunich\Mihratsiia\Core\App\Infrastructure\CompositionRoot;
use Polunich\Mihratsiia\Core\App\Presentation\PublicApi\CopyRecord;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobControl;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\History;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\RollbackControl;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusReader;
use Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi\Seeder;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Site\Presentation\PublicApi\SiteRecord;

/**
 * where a plugin or a theme starts in PHP:
 * it hands out what applies, reads and undoes the migrations,
 * the seeder, the control of the jobs, the history of the runs,
 * the sites and the copies of the core;
 * it words the reasons of the core and names the capability of the operator
 * for a screen of the migrations, and drops the tables of the core
 * as a plugin is deleted.
 * the classes of the core load once the core has booted,
 * at `after_setup_theme` (`mihratsiia_core_loaded`):
 * code that runs before calls it from a callback of that action
 *
 * @api
 */
final class Core
{
    /**
     * the migrator of this process, for code outside the core,
     * which cannot be handed one
     */
    public static function migrator(): Migrator
    {
        return CompositionRoot::migrator();
    }

    /**
     * the status reader of this process, which tells code outside the core
     * where the migrations of the extensions stand
     */
    public static function statusReader(): StatusReader
    {
        return CompositionRoot::statusReader();
    }

    /**
     * the control of the rollbacks of this process, which undoes a migrate run
     * or a whole job, and tells beforehand what that would undo,
     * for code outside the core
     */
    public static function rollbackControl(): RollbackControl
    {
        return CompositionRoot::rollbackControl();
    }

    /**
     * the seeder of this process, which lists, runs and creates the seeds
     * of the extensions for code outside the core: data for development,
     * a demonstration or tests
     */
    public static function seeder(): Seeder
    {
        return CompositionRoot::seeder();
    }

    /**
     * the control of the jobs of this process, which performs, reads,
     * stops and deletes the jobs of the core for code outside it
     */
    public static function jobControl(): JobControl
    {
        return CompositionRoot::jobControl();
    }

    /**
     * the history of the runs of this process, which reads the runs
     * of every site, what each migration came to in one
     * and what the runs of a job came to, for code outside the core
     */
    public static function history(): History
    {
        return CompositionRoot::history();
    }

    /**
     * the sites of the network of this process, a window at a time,
     * and how many the filter keeps, as the sites list of the REST API
     * and `wp mihratsiia site list` read them; what a module keeps of a site
     * is read from that module by the id of the site,
     * as `StatusReader::summaries()` does.
     * the filter is written as a job of the REST API writes its sites,
     * decoded to arrays, as `['url' => ['@containsi' => 'shop']]`,
     * and the sort names the fields to sort on,
     * each descending where it starts with `-`, as `['-url']`;
     * the id ends every order
     *
     * @param array<string, mixed>|null $filter the sites to read,
     *                                          every site where null
     * @param list<string> $sort the fields to sort on
     * @param int $offset how many sites to skip
     * @param int|null $limit how many sites to read at most,
     *                        null for every site from the offset on
     *
     * @return Page<SiteRecord>
     *
     * @throws InvalidArgumentException when the filter names a field
     *                                  or an operator the sites do not open,
     *                                  the sort names a field
     *                                  they are not sorted on, the offset
     *                                  is below 0 or the limit below 1
     * @throws DatabaseException
     */
    public static function sites(
        ?array $filter = null,
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        return CompositionRoot::siteRecords()->page(
            $filter,
            $sort,
            $offset,
            $limit,
        );
    }

    /**
     * the site of the id, null where the network of this process has none
     *
     * @throws InvalidArgumentException when the id is below 1
     * @throws DatabaseException
     */
    public static function site(int $siteId): ?SiteRecord
    {
        return CompositionRoot::siteRecords()->find($siteId);
    }

    /**
     * the copies of the core on this site, as this process sees them,
     * in the order they registered unless sorted otherwise, a window at a time,
     * and how many there are: each plugin and theme that installs the core
     * through composer bundles one, and the site runs the newest it can run.
     * composer runs the registration of a version once in a process,
     * so a version that several plugins or themes bundle unprefixed
     * is one copy, with the directory of the one wordpress loads first
     *
     * @param list<string> $sort the fields to sort on, `id` alone,
     *                           their place in that order,
     *                           each descending where it starts with `-`
     * @param int $offset how many copies to skip
     * @param int|null $limit how many copies to read at most,
     *                        null for every copy from the offset on
     *
     * @return Page<CopyRecord>
     *
     * @throws InvalidArgumentException when the sort names a field
     *                                  the copies are not sorted on,
     *                                  the offset is below 0
     *                                  or the limit below 1
     * @throws DatabaseException when the lowest version of the core
     *                           the tables need cannot be read
     */
    public static function copies(
        array $sort = [],
        int $offset = 0,
        ?int $limit = null,
    ): Page {
        return CompositionRoot::copyRecords($sort, $offset, $limit);
    }

    /**
     * a reason in words, in the language wordpress translates the request into:
     * the words of the module that told it, of any module
     */
    public static function wording(Reason $reason): string
    {
        return CompositionRoot::wordings()->of($reason);
    }

    /**
     * the capability wordpress grants the operator of the migrations,
     * by its name: `manage_network_options` on a network,
     * which its administrators alone hold,
     * and `manage_options` on a single site.
     * the REST API of the core asks for it, so a screen
     * or a notice that asks for it is shown to whom the REST API serves
     */
    public static function operatorCapability(): string
    {
        return CompositionRoot::operatorCapability();
    }

    /**
     * drops every table of the core, with what the ledger keeps
     * of each extension in every network of the installation,
     * and removes the option `mihratsiia_seen_code` of each site,
     * as the plugin that calls it is deleted: from its `uninstall.php`,
     * which wordpress runs before it deletes the files.
     * the tables are kept
     * unless `wp-config.php` defines `MIHRATSIIA_ALLOW_UNINSTALL` as `true`,
     * exactly, where the PHP error log tells of any other value;
     * and while a plugin,
     * must-use plugin or theme whose migrations the ledger keeps is installed,
     * other than the one that calls it:
     * its code would find the ledger empty and apply its migrations again.
     * a plugin that drops its own tables forgets its extension first
     * (`Migrator::forget()`). every copy of the core shares the tables,
     * and they come back as soon as code of the core uses them again
     *
     * @param string $pluginFile the main file of the plugin that is deleted,
     *                           as `__FILE__` there names it
     * @param int $lockWaitSeconds how long to wait for the runs
     *                             of every network to end
     *
     * @throws InvalidArgumentException when the plugin file names no plugin
     *                                  installed, or the wait is negative
     * @throws LockHeldException when a run of any network goes
     *                           on past the wait; nothing is dropped,
     *                           and the exception ends the request
     *                           before wordpress deletes the files,
     *                           so a later deletion tries again
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public static function uninstall(
        string $pluginFile,
        int $lockWaitSeconds = 0,
    ): UninstallReport {
        return CompositionRoot::uninstall($pluginFile, $lockWaitSeconds);
    }
}
