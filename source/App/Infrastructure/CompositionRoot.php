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

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\App\Infrastructure;

use Closure;
use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\App\Application\ReadCopies;
use Polunich\Mihratsiia\Core\App\Application\UninstallTables;
use Polunich\Mihratsiia\Core\App\Domain\Copies;
use Polunich\Mihratsiia\Core\App\Domain\UninstallReport;
use Polunich\Mihratsiia\Core\App\Presentation\Cli\ListCopies;
use Polunich\Mihratsiia\Core\App\Presentation\Cli\TopLevelNamespace;
use Polunich\Mihratsiia\Core\App\Presentation\Cli\Uninstall;
use Polunich\Mihratsiia\Core\App\Presentation\Hooks\PrefixedCopies;
use Polunich\Mihratsiia\Core\App\Presentation\Hooks\SiteHealth;
use Polunich\Mihratsiia\Core\App\Presentation\PublicApi\CopyRecord;
use Polunich\Mihratsiia\Core\App\Presentation\RestApi\Declaration;
use Polunich\Mihratsiia\Core\App\Presentation\RestApi\IsRequestToCore;
use Polunich\Mihratsiia\Core\App\Presentation\RestApi\UseCases;
use Polunich\Mihratsiia\Core\Job\Domain\JobFields;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\JobSiteFields;
use Polunich\Mihratsiia\Core\Job\Infrastructure\Composition as JobComposition;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\DeleteJobs;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\GetJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobArgument;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\JobRows;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\ListJobs;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Jobs\StopJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\JobEndPrinter;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\PerformJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Perform\StartAndPerformJob;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites\ConclusionOption;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites\JobSiteRows;
use Polunich\Mihratsiia\Core\Job\Presentation\Cli\Sites\ListJobSites;
use Polunich\Mihratsiia\Core\Job\Presentation\Hooks\Privacy as JobPrivacy;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobControl;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecords;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobStarter;
use Polunich\Mihratsiia\Core\Job\Presentation\Wording as JobWording;
use Polunich\Mihratsiia\Core\Ledger\Application\AutomaticMigration\ReadUnseenCode;
use Polunich\Mihratsiia\Core\Ledger\Domain\Registrations\AutomaticExtensions;
use Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\StatusEntryFields;
use Polunich\Mihratsiia\Core\Ledger\Domain\Status\Summaries\StatusSummaryFields;
use Polunich\Mihratsiia\Core\Ledger\Infrastructure\Composition as LedgerComposition;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Extensions\ForgetExtension;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Extensions\HandOverExtension;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrate\MigrateSites;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\CreateMigration;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ReportPrinter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\RequireExtensions;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Migrations\ShowStatus;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\CheckSites;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\GetNetworkOverview;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\GetSiteOverview;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\NetworkOverviewRows;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\SiteOverviewRows;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Overviews\StatusSummaryColumns;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Repair\RepairLedger;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\RollBack\RollbackPlanPrinter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\RollBack\RollBackRun;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\RollBack\RollBackWholeJob;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\GetRun;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\JobCountColumns;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\JobSiteCountColumns;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\ListOutcomes;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\ListRuns;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\RunArgument;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Cli\Runs\RunRows;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks\CheckSiteAutomatically;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks\MarkChangedSites;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks\MigrateNewSite;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks\MigrateSiteAutomatically;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks\Privacy as LedgerPrivacy;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Hooks\SeeToCodeAnew;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\ExtensionJobStarter;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\History;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\RollbackControl;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusReader;
use Polunich\Mihratsiia\Core\Ledger\Presentation\Wording as LedgerWording;
use Polunich\Mihratsiia\Core\Migration\Application\Calls\CallAtTarget;
use Polunich\Mihratsiia\Core\Migration\Domain\Area;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Composition as MigrationComposition;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\CreatedFilePrinter;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionArgument;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\ExtensionOption;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\RefusalPrinter;
use Polunich\Mihratsiia\Core\Migration\Presentation\Cli\TargetKindOption;
use Polunich\Mihratsiia\Core\Migration\Presentation\Wording as MigrationWording;
use Polunich\Mihratsiia\Core\Seed\Domain\Area as SeedArea;
use Polunich\Mihratsiia\Core\Seed\Domain\Outcomes\OutcomeFields;
use Polunich\Mihratsiia\Core\Seed\Domain\Refusals\RefusalFields;
use Polunich\Mihratsiia\Core\Seed\Infrastructure\Composition as SeedComposition;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\CreateSeed;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\ListSeeds;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Outcomes\ListOutcomes as ListSeedOutcomes;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Outcomes\StateOption;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\Refusals\ListRefusals;
use Polunich\Mihratsiia\Core\Seed\Presentation\Cli\SeedSites;
use Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi\Seeder;
use Polunich\Mihratsiia\Core\Seed\Presentation\Wording as SeedWording;
use Polunich\Mihratsiia\Core\Shared\Application\CurrentUser;
use Polunich\Mihratsiia\Core\Shared\Domain\DatabaseException;
use Polunich\Mihratsiia\Core\Shared\Domain\Limits;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockHeldException;
use Polunich\Mihratsiia\Core\Shared\Domain\Lock\LockUnavailableException;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Page;
use Polunich\Mihratsiia\Core\Shared\Domain\Paging\Window;
use Polunich\Mihratsiia\Core\Shared\Domain\QualifiedName;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Fields;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\NumberedRecord;
use Polunich\Mihratsiia\Core\Shared\Domain\Query\Query;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\Composition as SharedComposition;
use Polunich\Mihratsiia\Core\Shared\Infrastructure\ErrorLogLogger;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\AvailableFields;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Columns;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\CommandNamespace;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\QueryOptions;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\Tabular;
use Polunich\Mihratsiia\Core\Shared\Presentation\Cli\WpCliConsole;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\FilterEncoder;
use Polunich\Mihratsiia\Core\Shared\Presentation\RestApi\Filters\QueryParser;
use Polunich\Mihratsiia\Core\Shared\Presentation\Wordings;
use Polunich\Mihratsiia\Core\Site\Domain\SiteFields;
use Polunich\Mihratsiia\Core\Site\Infrastructure\Composition as SiteComposition;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\GetSite;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\ListSites;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\Printer;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteArgument;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteFilterOption;
use Polunich\Mihratsiia\Core\Site\Presentation\Cli\SiteRows;
use Polunich\Mihratsiia\Core\Site\Presentation\PublicApi\SiteRecords;
use Polunich\Mihratsiia\Core\Site\Presentation\Wording as SiteWording;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\Api;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\ApiBuilder;
use Polunich\Mihratsiia\Core\Vendor\Polunich\WpJsonApi\JsonApi;
use Polunich\Mihratsiia\Core\Vendor\Psr\Log\LoggerInterface;
use ReflectionException;
use ReflectionMethod;
use Throwable;
use WP_CLI;
use WP_CLI\DocParser;
use WP_Site;
use wpdb;

/**
 * the one composition root of the core, booted by the copy
 * of it the site selects (`core/bootstrap-functions-<version>.php`),
 * whichever plugin or theme bundles that copy.
 * it composes each module through its composition, once per process
 * and on first use, and hands each entry point the use cases it calls.
 * the process of another site is a child process in WP-CLI
 * and a loopback request on the web
 */
final class CompositionRoot
{
    /**
     * the version of this package,
     * which the contract of the REST API carries and each schema holds
     * against the lowest version of the core its tables keep;
     * a release sets it to its own, in the form of `CoreVersion`
     */
    public const string VERSION = '1.0.0-rc.4';

    /**
     * the lowest wordpress the core runs on; the registration
     * of the copy carries it (`core/bootstrap-functions-<version>.php`),
     * so a site on an older wordpress passes the copy over.
     * plugin check, which the plugin directory runs on a new plugin,
     * counts `array_any()` and `array_all()`, which the core calls,
     * as functions of wordpress 6.8, which brought polyfills of them,
     * and reads no `Requires PHP`, though on PHP 8.4 they are PHP's own
     * (plugin check 2.2.0, `WP_Functions_Compatibility_Check`):
     * a plugin that bundles the core states 6.8 at least.
     * wordpress 6.7 is the first tested with PHP 8.4, which the core requires;
     * what the core calls needs less:
     * 6.4 is the floor of the bundled wp-jsonapi,
     * and 6.2 brought the `%i` placeholder of `wpdb::prepare()` the ledger uses
     */
    public const string REQUIRED_WORDPRESS_VERSION = '6.8';

    /**
     * the text domain of the core's strings,
     * apart from that of the plugin or theme that bundles it:
     * wordpress loads the language pack of a domain just in time only
     * while the domain holds no translations (`get_translations_for_domain()`),
     * so the files of the core would keep the pack of a shared domain out.
     * each call of a translation function names the domain as a literal,
     * the one form the i18n sniff of the wordpress coding standards accepts
     */
    public const string TEXT_DOMAIN = 'mihratsiia-core';

    /**
     * the constant of `wp-config.php` that allows a plugin which bundles
     * the core to drop its tables as wordpress deletes it
     */
    private const string ALLOW_UNINSTALL = 'MIHRATSIIA_ALLOW_UNINSTALL';

    private static ?LoggerInterface $logger = null;

    /**
     * the network wordpress loaded the process for, null until it is read
     */
    private static ?NetworkId $networkId = null;

    private static ?SiteId $siteId = null;

    private static ?SharedComposition $shared = null;

    private static ?MigrationComposition $migration = null;

    private static ?LedgerComposition $ledger = null;

    private static ?SeedComposition $seed = null;

    private static ?SiteComposition $site = null;

    private static ?JobComposition $job = null;

    private static ?Migrator $migrator = null;

    private static ?StatusReader $statusReader = null;

    private static ?RollbackControl $rollbackControl = null;

    private static ?Seeder $seeder = null;

    private static ?JobControl $jobControl = null;

    private static ?History $history = null;

    /**
     * boots the core from the copy the site selected, once in a process
     * (`core/bootstrap-functions-<version>.php`), then tells code outside
     * that the core has loaded
     */
    public static function boot(): void
    {
        // read before code that switches the network can run
        self::networkId();

        // each object is named before it boots:
        // plugin check reads this file with a parser of PHP 7,
        // which `new MigrateNewSite(...)->boot()` of PHP 8.4 stops,
        // and its fallback takes the calls of wordpress here for code a direct
        // request would run, and reports the file as one without the guard
        // against a direct request
        $migrateNewSite = new MigrateNewSite(
            static fn() => self::migration()->registry,
            static fn() => self::job()->startAndPerform,
            static fn() => self::site()->newSites,
            static fn() => self::shared()->networks,
            self::processLimits(...),
            self::logger(),
        );
        $isRequestToCore          = new IsRequestToCore();
        $migrateSiteAutomatically = new MigrateSiteAutomatically(
            $isRequestToCore(...),
            self::readUnseenCode(...),
            static fn() => self::ledger()->migrateUnseenCode,
            static fn() => self::migration()->callIsolation,
            self::processLimits(...),
            self::siteId(),
            self::logger(),
        );
        $seeToCodeAnew = new SeeToCodeAnew(
            static fn() => self::ledger()->forgetSeenCode,
            self::siteId(),
            self::logger(),
        );
        $checkSiteAutomatically = new CheckSiteAutomatically(
            static fn() => self::ledger()->renewCheck,
            self::siteId(),
            self::logger(),
        );
        $markChangedSites = new MarkChangedSites(
            MigrationComposition::siteChangeActions(),
            MigrationComposition::networkChangeActions(),
            static fn() => self::ledger()->statusSummaries,
            static fn() => self::shared()->networks,
            self::logger(),
        );
        $jobPrivacy = new JobPrivacy(
            static fn() => self::job()->readUserHistory,
            static fn() => self::job()->eraseUserHistory,
            self::logger(),
        );
        $ledgerPrivacy = new LedgerPrivacy(
            static fn() => self::ledger()->runReader,
            static fn() => self::ledger()->eraseUserRuns,
            self::logger(),
        );
        $siteHealth = new SiteHealth(
            self::copies(...),
            self::floor(...),
            self::logger(),
        );
        $prefixedCopies = new PrefixedCopies(
            self::copies(...),
            FilterCopies::FILTER,
            self::VERSION,
        );

        $migrateNewSite->boot();
        $seeToCodeAnew->boot();
        $checkSiteAutomatically->boot();
        $markChangedSites->boot();
        $jobPrivacy->boot();
        $ledgerPrivacy->boot();
        $siteHealth->boot();

        // core drops the site's tables at priority 10
        add_action('wp_uninitialize_site', [self::class, 'forgetSite'], 20);

        // from the boot on,
        // wordpress loads no file of the core's domain just in time,
        // as it would a pack of the site's languages for a string translated
        // before `init` or for a switch of locale
        add_filter(
            'lang_dir_for_domain',
            self::languagesDirectory(...),
            10,
            2,
        );

        JsonApi::register(static fn(): Api => self::restApi()->build());

        add_action('rest_api_init', self::registerLoopbackEndpoint(...));

        // the notice of a prefixed copy is worded once the languages loaded
        self::atInit(self::followLocale(...));
        self::atInit($prefixedCopies->report(...));

        // under WP-CLI the command of the operator decides what is applied
        if (self::isWpCli()) {
            self::addCommands();
        } else {
            $migrateSiteAutomatically->boot();
        }

        /**
         * fires once the core has booted from the copy the site runs,
         * the newest of the copies the plugins and themes bundle
         * that the site can run: at `after_setup_theme`, or at once
         * where the first copy loads after it. the classes of the core
         * load from then on. where the site can run none of the copies,
         * each prefixed or needing a newer PHP or wordpress, the core
         * does not boot and the action does not fire
         */
        do_action('mihratsiia_core_loaded');
    }

    /**
     * the REST API of the core, declared without calling wordpress,
     * so the contract command builds it without wordpress.
     * the contract carries the version of this package (`VERSION`)
     */
    public static function restApi(): ApiBuilder
    {
        return Declaration::define(
            self::VERSION,
            new UseCases(
                static fn() => self::ledger()->gatherStatus,
                static fn() => self::site()->directory,
                static fn() => self::ledger()->readStatusSummaries,
                static fn() => self::ledger()->readSiteOverview,
                static fn() => self::ledger()->readNetworkOverview,
                static fn() => self::ledger()->readNetworkStatus,
                static fn() => self::ledger()->prepareMigrateRun,
                static fn() => self::ledger()->prepareNetworkMigrateRun,
                static fn() => self::ledger()->prepareRepair,
                static fn() => self::ledger()->prepareNetworkRepair,
                static fn() => self::ledger()->readRollbackPlan,
                static fn() => self::ledger()->readJobRollbackPlan,
                static fn() => self::job()->start,
                static fn() => self::job()->performStep,
                static fn() => self::job()->stop,
                static fn() => self::job()->delete,
                static fn() => self::job()->reader,
                static fn() => self::ledger()->runReader,
                static fn() => self::seed()->readSeeds,
                static fn() => self::seed()->readOutcomes,
                static fn() => self::seed()->readRefusals,
                self::readCopies(...),
                WebRequest::limits(...),
            ),
            static fn(): CurrentUser => self::shared()->currentUser,
            self::logger(),
            self::fields(),
            self::wordings(),
        );
    }

    /**
     * every field a query of sites knows:
     * the platform's, then those each module adds below a site,
     * assembled without calling wordpress, as the REST API is declared
     */
    public static function fields(): Fields
    {
        return new Fields(
            ...SiteFields::all(),
            ...StatusSummaryFields::all(),
        );
    }

    /**
     * the capability wordpress grants the operator, by its name
     */
    public static function operatorCapability(): string
    {
        return self::shared()->operatorCapability();
    }

    /**
     * the reasons of every module in words, each module's own first,
     * as the reasons of a job and of its sites may be of any module;
     * assembled without calling wordpress, as the REST API is declared
     */
    public static function wordings(): Wordings
    {
        return new Wordings([
            QualifiedName::PLATFORM_NAMESPACE => [
                JobWording::ofModule(...),
                SiteWording::ofModule(...),
            ],
            Area::NAMESPACE_NAME => [
                LedgerWording::ofModule(...),
                MigrationWording::ofModule(...),
            ],
            SeedArea::NAMESPACE_NAME => [SeedWording::ofModule(...)],
        ]);
    }

    /**
     * the migrator of this process, built once
     */
    public static function migrator(): Migrator
    {
        return self::$migrator ??= new Migrator(
            self::ledger()->prepareMigrateRun,
            self::ledger()->prepareNetworkMigrateRun,
            self::ledger()->prepareRepair,
            self::ledger()->prepareNetworkRepair,
            self::migration()->createMigrationFile,
            self::migration()->installedCode,
            self::shared()->sites,
            self::jobStarter(),
            self::extensionJobStarter(),
        );
    }

    /**
     * what reads the status of the migrations in this process, built once
     */
    public static function statusReader(): StatusReader
    {
        return self::$statusReader ??= new StatusReader(
            self::ledger()->readStatus,
            self::ledger()->gatherStatus,
            self::ledger()->readNetworkStatus,
            self::ledger()->readStatusSummaries,
            self::ledger()->readNetworkOverview,
            self::ledger()->readSiteOverview,
            self::ledger()->hasOutstandingMigrations,
            self::jobStarter(),
        );
    }

    /**
     * the control of the rollbacks of this process, built once
     */
    public static function rollbackControl(): RollbackControl
    {
        return self::$rollbackControl ??= new RollbackControl(
            self::ledger()->planRollback,
            self::ledger()->readRollbackPlan,
            self::ledger()->readJobRollbackPlan,
            self::ledger()->prepareJobRollback,
            self::jobStarter(),
            self::extensionJobStarter(),
        );
    }

    /**
     * the seeder of this process, built once
     */
    public static function seeder(): Seeder
    {
        return self::$seeder ??= new Seeder(
            self::seed()->readSeeds,
            self::seed()->prepareSeedRun,
            self::seed()->readOutcomes,
            self::seed()->readRefusals,
            self::seed()->createSeedFile,
            self::jobStarter(),
            self::extensionJobStarter(),
        );
    }

    /**
     * the control of the jobs of this process, built once
     */
    public static function jobControl(): JobControl
    {
        return self::$jobControl ??= new JobControl(
            self::job()->reader,
            self::job()->perform,
            self::job()->performStep,
            self::job()->stop,
            self::job()->delete,
            self::jobRecords(),
            self::processLimits(...),
        );
    }

    /**
     * the history of the runs of this process, built once
     */
    public static function history(): History
    {
        return self::$history ??= new History(self::ledger()->runReader);
    }

    /**
     * what the runs of this process call a migration through:
     * the guard of its queries and the switch to the site of its target
     */
    public static function callAtTarget(): CallAtTarget
    {
        return self::migration()->callAtTarget;
    }

    /**
     * a deleted site is forgotten (`Site\Application\Forget`),
     * waiting for the lock as long as the process waits for a migrate run:
     * a request not at all, WP-CLI as long as it takes.
     * a failure is logged, not thrown:
     * a row left behind is harmless, and the next repair removes it;
     * an error page in the middle of deleting a site is not
     */
    public static function forgetSite(WP_Site $site): void
    {
        try {
            (self::site()->forget)(
                new SiteId((int) $site->blog_id),
                self::processLimits(),
            );
        } catch (Throwable $exception) {
            self::logger()->error(
                'could not remove the ledger rows of site {siteId}',
                ['siteId' => $site->blog_id, 'exception' => $exception],
            );
        }
    }

    /**
     * drops every table of the core as a plugin that bundles it is deleted,
     * where `wp-config.php` defines `MIHRATSIIA_ALLOW_UNINSTALL` as `true`,
     * exactly: a constant of the site allows it, as `WP_ALLOW_REPAIR` allows
     * the repair of the database. the plugin leaves, so its own extensions
     * refuse nothing (`UninstallTables`)
     *
     * @param string $pluginFile the main file of the plugin that leaves,
     *                           as `__FILE__` there names it
     *
     * @throws InvalidArgumentException when the plugin file names no plugin
     *                                  installed, or the wait is negative
     * @throws LockHeldException when another process holds the lock
     *                           past the wait
     * @throws LockUnavailableException
     * @throws DatabaseException
     */
    public static function uninstall(
        string $pluginFile,
        int $lockWaitSeconds,
    ): UninstallReport {
        $deletedOwner = self::migration()->installedCode->installedOwner(
            OwnerKind::Plugin,
            $pluginFile,
        );

        if (null === $deletedOwner) {
            throw new InvalidArgumentException(
                sprintf('the file "%s" names no plugin installed', $pluginFile),
            );
        }

        $limits = self::processLimits()->narrowedTo(
            new Limits($lockWaitSeconds),
        );

        if (! defined(self::ALLOW_UNINSTALL)) {
            return UninstallReport::notAllowed();
        }

        // a value other than `true` keeps the tables, `'false'` among them;
        // the log tells of it, as wordpress shows nothing of the deletion
        if (true !== constant(self::ALLOW_UNINSTALL)) {
            self::logger()->warning(
                '{constant} is defined, but not as true, so the tables of the core were kept',
                ['constant' => self::ALLOW_UNINSTALL],
            );

            return UninstallReport::notAllowed();
        }

        return (self::uninstallTables())(
            deletedOwners: [$deletedOwner],
            leavingOwners: [],
            lockWaitSeconds: $limits->lockWaitSeconds,
        );
    }

    /**
     * removes all that the core keeps with no check:
     * `uninstall()` and the command remove it once their check passes.
     * of the tables, those that reference the jobs go before the jobs,
     * and last what every module shares, the versions of their schemas.
     * the options of the core on the sites go before the tables:
     * a removal that fails midway leaves tables, which an operator notices,
     * never options alone
     *
     * @throws DatabaseException
     */
    public static function removeData(): void
    {
        self::ledger()->removeOptions();
        self::seed()->dropTables();
        self::ledger()->dropTables();
        self::job()->dropTables();
        self::site()->dropTables();
        self::shared()->dropTables();
    }

    /**
     * the commands of WP-CLI,
     * each resolving what it calls when it runs, after wordpress loaded:
     * the top-level namespace of the core with the groups and the commands
     * of an operator it lists below it (`TopLevelNamespace::SUBCOMMANDS`),
     * then the one a child process answers by, below the top-level namespace,
     * which the composition of `Site` is handed to start it by
     */
    private static function addCommands(): void
    {
        $console = new WpCliConsole();
        $sites   = static fn() => self::shared()->sites;
        $printer = new Printer(
            static fn() => self::site()->directory,
            self::wordings()->of(...),
        );
        $reports = new ReportPrinter(
            $console,
            $printer,
            new RefusalPrinter($console, $printer, 'migrations'),
        );
        $seedRefusals    = new RefusalPrinter($console, $printer, 'seeds');
        $jobEnd          = new JobEndPrinter($console, $printer);
        $startAndPerform = new StartAndPerformJob(
            static fn() => self::job()->startAndPerform,
            $sites,
            $jobEnd,
            $console,
            $printer,
        );
        $siteDirectory    = static fn() => self::site()->directory;
        $siteFilterOption = new SiteFilterOption(self::fields(), $console);
        $extensionOption  = new ExtensionOption($console);
        $status           = new ShowStatus(
            static fn() => self::ledger()->gatherStatus,
            static fn() => self::ledger()->readNetworkStatus,
            $sites,
            $siteDirectory,
            $siteFilterOption,
            $extensionOption,
            new QueryOptions(StatusEntryFields::all(), 'migrations', $console),
            $console,
            $printer,
            $reports,
        );
        $requireExtensions = new RequireExtensions(
            static fn() => self::ledger()->prepareExtensionCheck,
            static fn() => self::ledger()->requireExtensionSites,
            static fn() => self::job()->startAndPerform,
            $siteDirectory,
            $console,
            $printer,
        );
        $runReader = static fn() => self::ledger()->runReader;
        $jobRows   = new JobRows(
            self::columns(
                JobRows::class,
                [JobCountColumns::class => new JobCountColumns($runReader)],
            ),
            self::jobRecords(),
            $printer,
        );
        $jobSiteRows = new JobSiteRows(
            self::columns(
                JobSiteRows::class,
                [
                    JobSiteCountColumns::class
                        => new JobSiteCountColumns($runReader),
                ],
            ),
            self::jobRecords(),
            $printer,
        );
        $jobArgument       = new JobArgument($console);
        $rollbackPlans     = new RollbackPlanPrinter($console, $reports);
        $siteArgument      = new SiteArgument($console);
        $runArgument       = new RunArgument($console);
        $extensionArgument = new ExtensionArgument($console);
        $targetKindOption  = new TargetKindOption($console);
        $createdFiles      = new CreatedFilePrinter($console);
        $conclusionOption  = new ConclusionOption($console);
        $runRows           = new RunRows($printer);
        $siteRows          = new SiteRows(
            self::columns(
                SiteRows::class,
                [
                    StatusSummaryColumns::class => new StatusSummaryColumns(
                        static fn() => self::ledger()->readStatusSummaries,
                        $printer,
                    ),
                ],
            ),
        );
        $commands = [
            ShowStatus::class         => $status,
            GetNetworkOverview::class => new GetNetworkOverview(
                static fn() => self::ledger()->readNetworkOverview,
                new NetworkOverviewRows(),
                $console,
                $printer,
            ),
            GetSiteOverview::class => new GetSiteOverview(
                static fn() => self::ledger()->readSiteOverview,
                new SiteOverviewRows(),
                $siteArgument,
                $console,
                $printer,
            ),
            CheckSites::class => new CheckSites(
                $startAndPerform,
                $sites,
                $siteFilterOption,
                $console,
                $printer,
            ),
            MigrateSites::class => new MigrateSites(
                $startAndPerform,
                $requireExtensions,
                static fn() => self::ledger()->prepareMigrateRun,
                static fn() => self::ledger()->prepareNetworkMigrateRun,
                $status,
                $sites,
                $siteFilterOption,
                $extensionOption,
                $console,
                $printer,
                $reports,
            ),
            RepairLedger::class => new RepairLedger(
                $startAndPerform,
                $requireExtensions,
                static fn() => self::ledger()->prepareRepair,
                static fn() => self::ledger()->prepareNetworkRepair,
                $sites,
                $siteFilterOption,
                $extensionOption,
                $console,
                $reports,
            ),
            RollBackRun::class => new RollBackRun(
                $startAndPerform,
                static fn() => self::ledger()->planRollback,
                $sites,
                $console,
                $printer,
                $reports,
                $rollbackPlans,
                $runArgument,
                $jobArgument,
                new RollBackWholeJob(
                    $startAndPerform,
                    static fn() => self::ledger()->readJobRollbackPlan,
                    static fn() => self::ledger()->prepareJobRollback,
                    $console,
                    $printer,
                    $reports,
                    $rollbackPlans,
                ),
            ),
            HandOverExtension::class => new HandOverExtension(
                $startAndPerform,
                $sites,
                $console,
                $reports,
                $extensionArgument,
            ),
            ForgetExtension::class => new ForgetExtension(
                $startAndPerform,
                $sites,
                static fn() => self::ledger()->owners,
                static fn() => self::shared()->networks,
                $console,
                $reports,
                $extensionArgument,
            ),
            CreateMigration::class => new CreateMigration(
                static fn() => self::migration()->createMigrationFile,
                $extensionArgument,
                $targetKindOption,
                $console,
                $printer,
                $createdFiles,
            ),
            ListRuns::class => new ListRuns(
                $runReader,
                $runRows,
                $jobArgument,
                $siteArgument,
                $conclusionOption,
                new QueryOptions(RunFields::all(), 'runs', $console),
                $console,
            ),
            GetRun::class => new GetRun(
                $runReader,
                $runRows,
                $runArgument,
                $console,
            ),
            ListOutcomes::class => new ListOutcomes(
                $runReader,
                $runArgument,
                new QueryOptions(
                    NumberedRecord::fields(),
                    'outcomes',
                    $console,
                ),
                $console,
                $printer,
            ),
            ListSeeds::class => new ListSeeds(
                static fn() => self::seed()->readSeeds,
                $extensionOption,
                $seedRefusals,
                $console,
                $printer,
            ),
            SeedSites::class => new SeedSites(
                $startAndPerform,
                $requireExtensions,
                static fn() => self::seed()->prepareSeedRun,
                static fn() => self::seed()->environment,
                $sites,
                $siteFilterOption,
                $extensionOption,
                $console,
                $printer,
                $seedRefusals,
            ),
            CreateSeed::class => new CreateSeed(
                static fn() => self::seed()->createSeedFile,
                $extensionArgument,
                $targetKindOption,
                $console,
                $printer,
                $createdFiles,
            ),
            ListSeedOutcomes::class => new ListSeedOutcomes(
                static fn() => self::seed()->readOutcomes,
                $jobArgument,
                new StateOption($console),
                new QueryOptions(OutcomeFields::all(), 'outcomes', $console),
                $console,
                $printer,
            ),
            ListRefusals::class => new ListRefusals(
                static fn() => self::seed()->readRefusals,
                $jobArgument,
                $siteArgument,
                new QueryOptions(RefusalFields::all(), 'refusals', $console),
                $console,
                $printer,
            ),
            ListJobs::class => new ListJobs(
                static fn() => self::job()->reader,
                $jobRows,
                new QueryOptions(JobFields::all(), 'jobs', $console),
                $console,
            ),
            GetJob::class => new GetJob(
                static fn() => self::job()->reader,
                $jobRows,
                $jobArgument,
                $console,
            ),
            ListJobSites::class => new ListJobSites(
                static fn() => self::job()->reader,
                $jobSiteRows,
                $jobArgument,
                $conclusionOption,
                new QueryOptions(JobSiteFields::all(), 'sites', $console),
                $console,
            ),
            PerformJob::class => new PerformJob(
                static fn() => self::job()->perform,
                $jobArgument,
                $jobEnd,
                $console,
                $printer,
            ),
            StopJob::class => new StopJob(
                static fn() => self::job()->stop,
                $jobArgument,
                $console,
                $printer,
            ),
            DeleteJobs::class => new DeleteJobs(
                static fn() => self::job()->delete,
                $jobArgument,
                $console,
                $printer,
            ),
            ListSites::class => new ListSites(
                $siteDirectory,
                new QueryOptions(self::fields(), 'sites', $console),
                $siteRows,
                $console,
            ),
            GetSite::class => new GetSite(
                $siteDirectory,
                $siteRows,
                $siteArgument,
                $console,
            ),
            ListCopies::class => new ListCopies(
                self::readCopies(...),
                new QueryOptions(NumberedRecord::fields(), 'copies', $console),
                $console,
            ),
            Uninstall::class => new Uninstall(
                self::uninstallTables(...),
                static fn() => self::ledger()->owners,
                static fn() => self::shared()->networks,
                $extensionOption,
                $console,
                $printer,
                $reports,
            ),
        ];

        WP_CLI::add_command(TopLevelNamespace::NAME, TopLevelNamespace::class);
        self::addSubcommands(
            TopLevelNamespace::NAME,
            TopLevelNamespace::SUBCOMMANDS,
            $commands,
        );
        WP_CLI::add_command(
            TopLevelNamespace::NAME . ' ' . SiteComposition::SERVE_COMMAND,
            SiteComposition::serveCommand(
                static fn() => self::site()->serveSentCall,
                static fn() => self::site()->codec,
            ),
        );
    }

    /**
     * registers what a namespace lists below it,
     * the namespaces with what they list in turn
     * (`CommandNamespace::SUBCOMMANDS`), as the reference documents them
     *
     * @param array<string, class-string> $subcommands
     * @param array<class-string, object> $commands the object of each command
     *                                              by the class it is of
     */
    private static function addSubcommands(
        string $namespace,
        array $subcommands,
        array $commands,
    ): void {
        foreach ($subcommands as $name => $class) {
            $line = $namespace . ' ' . $name;

            if (is_subclass_of($class, CommandNamespace::class)) {
                WP_CLI::add_command($line, $class);
                self::addSubcommands($line, $class::SUBCOMMANDS, $commands);

                continue;
            }

            $command = $commands[$class] ?? null;

            if (null === $command) {
                throw new LogicException(
                    sprintf('the command "%s" has no object', $line),
                );
            }

            WP_CLI::add_command(
                $line,
                $command,
                $command instanceof Tabular
                    ? ['longdesc' => self::longdesc($command)]
                    : [],
            );
        }
    }

    /**
     * the long description WP-CLI shows of a command
     * that prints rows of a kind: that of the doc comment of its `__invoke()`,
     * with the fields of its rows listed below `## AVAILABLE FIELDS`,
     * those of the modules among them
     *
     * @throws LogicException when the command has no `__invoke()`,
     *                        or its doc comment no paragraph of the fields
     */
    private static function longdesc(Tabular $command): string
    {
        try {
            $docComment = (string) new ReflectionMethod(
                $command,
                '__invoke',
            )->getDocComment();
        } catch (ReflectionException $exception) {
            throw new LogicException(
                sprintf('%s is invoked by no `__invoke()`', $command::class),
                0,
                $exception,
            );
        }

        return new DocParser(
            AvailableFields::listed($docComment, $command->rows()->fields()),
        )->get_longdesc();
    }

    /**
     * the columns the modules add to the rows of a class, in the order
     * the core lists them (`TopLevelNamespace::COLUMNS`)
     *
     * @template K
     *
     * @param class-string $rows
     * @param array<class-string, Columns<K>> $objects the object of each
     *                                                 by its class
     *
     * @return list<Columns<K>>
     *
     * @throws LogicException when the objects are not of the classes listed
     */
    private static function columns(string $rows, array $objects): array
    {
        $listed = TopLevelNamespace::COLUMNS[$rows] ?? [];

        if (array_keys($objects) !== $listed) {
            throw new LogicException(
                sprintf(
                    'the rows of %s take the columns of [%s], and the core builds those of [%s]',
                    $rows,
                    implode(', ', $listed),
                    implode(', ', array_keys($objects)),
                ),
            );
        }

        return array_values($objects);
    }

    /**
     * the records of jobs code outside the core and WP-CLI read,
     * written as the REST API writes a job
     */
    private static function jobRecords(): JobRecords
    {
        return new JobRecords(
            Declaration::jobParameterShapes(
                static fn() => self::ledger()->prepareMigrateRun,
                static fn() => self::ledger()->prepareNetworkMigrateRun,
                static fn() => self::ledger()->prepareRepair,
                static fn() => self::ledger()->prepareNetworkRepair,
            )->members(...),
            new FilterEncoder(),
        );
    }

    /**
     * what starts the jobs code outside the core asks for
     */
    private static function jobStarter(): JobStarter
    {
        return new JobStarter(
            self::job()->start,
            self::job()->startAndPerform,
            self::job()->reader,
            self::jobRecords(),
            self::shared()->sites,
            self::fields(),
            self::processLimits(...),
        );
    }

    /**
     * what performs in this process the jobs of the extensions it registers
     */
    private static function extensionJobStarter(): ExtensionJobStarter
    {
        return new ExtensionJobStarter(self::jobStarter());
    }

    private static function uninstallTables(): UninstallTables
    {
        return new UninstallTables(
            self::shared()->installationLock,
            self::ledger()->ownership,
            new AutomaticExtensions(self::ledger()->registrations),
            self::removeData(...),
        );
    }

    /**
     * the copies of the core on the site, this one the selected copy
     */
    private static function copies(): Copies
    {
        return new FilterCopies(self::directory())->copies();
    }

    /**
     * the sites of the network as code outside the core reads them
     */
    public static function siteRecords(): SiteRecords
    {
        return new SiteRecords(self::site()->directory, self::fields());
    }

    /**
     * the copies of the core on the site as code outside the core reads them,
     * a window at a time
     *
     * @param list<string> $sort
     *
     * @return Page<CopyRecord>
     *
     * @throws InvalidArgumentException when the sort names a field
     *                                  the copies are not sorted on,
     *                                  the offset is below 0
     *                                  or the limit below 1
     * @throws DatabaseException
     */
    public static function copyRecords(
        array $sort,
        int $offset,
        ?int $limit,
    ): Page {
        $query = new Query(
            order: QueryParser::forArguments(
                NumberedRecord::fields(),
                'copies',
            )->orders($sort),
            window: new Window($offset, $limit),
            isTotalCountRequested: true,
        );

        return self::readCopies()($query)->map(
            static fn(NumberedRecord $copy): CopyRecord
                => CopyRecord::fromView($copy->record),
        );
    }

    /**
     * what the selection made of each copy of the core on the site,
     * and whether it is as new as the tables need
     */
    private static function readCopies(): ReadCopies
    {
        return new ReadCopies(self::copies(...), self::floor(...));
    }

    /**
     * the lowest version of the core its tables need,
     * read whatever version this copy is, as it tells why the copy
     * is refused the tables
     *
     * @throws DatabaseException
     */
    private static function floor(): ?string
    {
        return self::shared()->schemaVersions->highestCompatibleCoreVersion();
    }

    /**
     * the directory of this copy of the core, as its bootstrap registers it
     */
    private static function directory(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * where wordpress looks for the languages of a domain
     * it loads just in time: nowhere for the core's domain
     */
    private static function languagesDirectory(
        mixed $path,
        string $domain,
    ): mixed {
        if (self::TEXT_DOMAIN === $domain) {
            return false;
        }

        return $path;
    }

    /**
     * the route a process of another site calls this one by
     */
    private static function registerLoopbackEndpoint(): void
    {
        $endpoint = SiteComposition::loopbackEndpoint(
            static fn() => self::site()->loopbackKeys,
            static fn() => self::site()->serveSentCall,
            self::siteId(),
            Declaration::ROUTE_NAMESPACE,
            WebRequest::limits(...),
            self::logger(),
            static fn() => self::site()->codec,
        );

        $endpoint->register();
    }

    /**
     * the core's strings read as the selected copy translates them:
     * every file of the core's domain loaded before the copy's first load,
     * as a pack for a string translated before the boot,
     * is unloaded first, since wordpress reads a string
     * from the first file of a domain that holds it.
     * a switch of locale
     * and its restore load the languages for the locale the switch gives,
     * which the translations of every domain follow
     */
    private static function followLocale(): void
    {
        unload_textdomain(self::TEXT_DOMAIN);
        self::loadLanguages(determine_locale());
        add_action(
            'change_locale',
            static fn(string $locale) => self::loadLanguages($locale),
        );
    }

    /**
     * the languages of this copy of the core for a locale,
     * from its own directory alone;
     * wordpress reads the `.l10n.php` beside the `.mo` first,
     * and a site replaces them with the `load_textdomain_mofile` filter
     */
    private static function loadLanguages(string $locale): void
    {
        load_textdomain(
            self::TEXT_DOMAIN,
            sprintf(
                '%s/languages/%s-%s.mo',
                self::directory(),
                self::TEXT_DOMAIN,
                $locale,
            ),
            $locale,
        );
    }

    /**
     * runs the work at `init`, or at once where `init` has fired,
     * as on the request that activates a plugin
     *
     * @param Closure(): void $work
     */
    private static function atInit(Closure $work): void
    {
        if (did_action('init') > 0) {
            $work();

            return;
        }

        add_action('init', $work);
    }

    /**
     * the one log of the core, handed to every part that tells of a failure.
     * it is made apart from the composition of `Shared`, which needs `$wpdb`:
     * the REST API is declared with it where wordpress is not loaded
     */
    private static function logger(): LoggerInterface
    {
        return self::$logger ??= new ErrorLogLogger();
    }

    private static function shared(): SharedComposition
    {
        return self::$shared ??= new SharedComposition(
            self::database(),
            self::logger(),
            self::VERSION,
            self::networkId(),
            self::siteId(),
            self::processLimits(...),
        );
    }

    /**
     * the network of the process, read once: code that switches the network
     * later changes nothing of what the core serves
     */
    private static function networkId(): NetworkId
    {
        return self::$networkId ??= new NetworkId(get_current_network_id());
    }

    /**
     * the site of the process, the one wordpress loaded it for, read once.
     * on a multisite it is in `$current_blog`, which `switch_to_blog()` leaves
     * as it is: the core may boot in a process switched already,
     * as where code activates the first plugin that bundles it on another site
     */
    private static function siteId(): SiteId
    {
        return self::$siteId ??= new SiteId(self::loadedSiteId());
    }

    private static function loadedSiteId(): int
    {
        $site = $GLOBALS['current_blog'] ?? null;

        return $site instanceof WP_Site
            ? (int) $site->blog_id
            : get_current_blog_id();
    }

    private static function readUnseenCode(): ReadUnseenCode
    {
        return LedgerComposition::readUnseenCode(
            self::shared(),
            self::migration(),
        );
    }

    private static function migration(): MigrationComposition
    {
        return self::$migration ??= new MigrationComposition(
            self::database(),
            self::shared()->connection,
            self::shared()->coreTables,
            self::shared()->networks,
            self::shared()->sites,
            self::shared()->clock,
            self::logger(),
        );
    }

    private static function ledger(): LedgerComposition
    {
        self::composeModules();

        if (null === self::$ledger) {
            throw new LogicException('the ledger was not composed');
        }

        return self::$ledger;
    }

    private static function seed(): SeedComposition
    {
        self::composeModules();

        if (null === self::$seed) {
            throw new LogicException('the seeds were not composed');
        }

        return self::$seed;
    }

    private static function site(): SiteComposition
    {
        self::composeModules();

        if (null === self::$site) {
            throw new LogicException('the sites were not composed');
        }

        return self::$site;
    }

    private static function job(): JobComposition
    {
        self::composeModules();

        if (null === self::$job) {
            throw new LogicException('the jobs were not composed');
        }

        return self::$job;
    }

    /**
     * `Site`, `Job`, `Ledger` and `Seed` together, once:
     * the last two register with the first two, so none is used before.
     * with the sites they register what serves and carries their kinds of call,
     * with the jobs their kinds of job, and the ledger adds the source
     * of its fields of a site and what it keeps of one.
     * then every field has a source,
     * every class of call served here a codec and every codec a handler,
     * and every kind of job a codec of its parameters
     * and every such codec a kind, or the composition fails
     */
    private static function composeModules(): void
    {
        if (null !== self::$site) {
            return;
        }

        if (self::isWpCli()) {
            $site = SiteComposition::forWpCli(
                self::shared(),
                self::fields(),
                TopLevelNamespace::NAME,
            );
        } else {
            $site = SiteComposition::forWebRequests(
                self::shared(),
                self::fields(),
                Declaration::ROUTE_NAMESPACE,
            );
        }

        $job = new JobComposition(self::shared(), $site);

        $ledger = new LedgerComposition(
            self::shared(),
            self::migration(),
            $site,
            $job,
        );
        $seed = new SeedComposition(
            self::shared(),
            self::migration(),
            $site,
            $job,
            $ledger,
        );

        $site->fieldSources->verify($site->fields);
        $site->codec->verify($site->serveHere);
        $job->parameters->verify($job->kinds);

        self::$job    = $job;
        self::$ledger = $ledger;
        self::$seed   = $seed;
        self::$site   = $site;
    }

    private static function isWpCli(): bool
    {
        return defined('WP_CLI') && WP_CLI && class_exists(WP_CLI::class);
    }

    /**
     * the limits of work in this process:
     * none in WP-CLI, whose `max_execution_time` is 0 and whose caller waits
     * as long as it takes, those of the request on the web
     */
    private static function processLimits(): Limits
    {
        return self::isWpCli() ? Limits::unbounded() : WebRequest::limits();
    }

    private static function database(): wpdb
    {
        global $wpdb;

        if (! $wpdb instanceof wpdb) {
            throw new LogicException('$wpdb is not set up yet');
        }

        return $wpdb;
    }
}
