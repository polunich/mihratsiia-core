# examples

## change a lot of data in steps

a change too long for one request implements `Batched` instead of `Migration`: the runner calls `step()` with the cursor the step before returned, until a step returns null. the cursor is kept after every step, so a migrate run that reached its time limit goes on from there the next time.

a cursor is a place in the data, such as the id of the last post done, and fails the migration past `Batched::MAXIMUM_CURSOR_BYTES`. a migration with more to carry from step to step keeps that in a table of its extension and returns the id of its row.

a step must be safe to run twice: this one marks the same posts again.

`recipes/migrations/site/2026_03_02_000001_mark_posts_reviewed.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;

return new class implements Batched {
    public function step(Context $context, ?string $cursor): ?string
    {
        global $wpdb;

        // the cursor is the id of the last post of the step before;
        // a step run again marks the same posts again, which changes nothing
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}"
                    . ' WHERE ID > %d ORDER BY ID LIMIT 100',
                (int) $cursor,
            ),
        );

        foreach ($ids as $id) {
            update_post_meta((int) $id, '_recipes_reviewed', '1');
        }

        return [] === $ids ? null : (string) end($ids);
    }
};
```

## make a migration that can be undone

a migration that also implements `Reversible` has a `down()`. `rollback` undoes one migrate run, its newest migration first, and only where every versioned migration of that migrate run can be undone.

`down()` must be safe to run again, as `up()` is: a rollback cut off after `down()` leaves the migration rolling back, and the next rollback runs `down()` again, so this one drops the table only where it exists. a `down()` that fails, or a rollback cut off, leaves the migration for the next migrate run, which applies it again on top of what is left.

`recipes/migrations/site/2026_03_01_000001_create_bookmarks.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Reversible;

return new class implements Migration, Reversible {
    public function up(Context $context): void
    {
        global $wpdb;

        $wpdb->query(
            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}recipes_bookmarks (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                url varchar(191) NOT NULL,
                PRIMARY KEY (id)
            ) {$wpdb->get_charset_collate()}",
        );
    }

    public function down(Context $context): void
    {
        global $wpdb;

        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}recipes_bookmarks");
    }
};
```

```sh
wp mihratsiia migration rollback
```

## keep a role or a setting in step with a file

a file whose name starts with `R__` is repeatable: it is applied again whenever the file changes. it suits what is defined whole each time, such as roles, capabilities and settings.

`recipes/migrations/site/R__bookmark_roles.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

// the name starts with `R__`, so the file is applied again whenever it changes:
// add a capability here, and the next migrate run gives it to the role
// on every site
return new class implements Migration {
    public function up(Context $context): void
    {
        remove_role('bookmark_editor');
        add_role(
            'bookmark_editor',
            'bookmark editor',
            ['read' => true, 'edit_posts' => true],
        );
    }
};
```

## apply a migration only where it makes sense

a migration that implements `Conditional` is asked `isApplicable()` before it runs. where it answers false the migration is skipped without a row in the ledger, and the next migrate run asks again; the history tells of the skip.

`recipes/migrations/site/2026_03_03_000001_start_sharing.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Conditional;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

return new class implements Migration, Conditional {
    public function isApplicable(Context $context): bool
    {
        // asked by every migrate run until it answers true:
        // a site that turns sharing on later gets the migration then
        return 'on' === get_option('recipes_sharing');
    }

    public function up(Context $context): void
    {
        add_option('recipes_shared_since', gmdate('Y-m-d'));
    }
};
```

## bring what another runner applied

a plugin that applied migrations with a runner of its own hands its record over as a `Baseline`: what the baseline lists is taken as applied and is not run here. it is read until the extension has rows of its own in the ledger, and never after.

the extension takes the baseline where the plugin registers it.

`recipes/old-record.php`:

```php
<?php

declare(strict_types=1);

namespace Recipes;

use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline;
use Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;

/**
 * what the plugin applied with a runner of its own, which kept the names
 * of the applied migrations of a site in the option `recipes_applied`
 */
final class OldRecord implements Baseline
{
    public function entries(): iterable
    {
        // a single site has no other site to ask,
        // and none of the functions that ask one
        $siteIds = is_multisite()
            ? get_sites(['fields' => 'ids', 'number' => 0])
            : [get_current_blog_id()];

        foreach ($siteIds as $siteId) {
            $names = is_multisite()
                ? get_blog_option($siteId, 'recipes_applied', [])
                : get_option('recipes_applied', []);

            foreach (is_array($names) ? $names : [] as $name) {
                yield new BaselineEntry(
                    (string) $name,
                    Target::site(new SiteId($siteId)),
                );
            }
        }
    }
}
```

`recipes/recipes.php`:

```php
declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Recipes\OldRecord;

use function Recipes\laravel_adapter;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/old-record.php';
require_once __DIR__ . '/laravel.php';
require_once __DIR__ . '/apply.php';
require_once __DIR__ . '/after-update.php';
require_once __DIR__ . '/failures.php';

function recipes_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'recipes',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withBaseline(new OldRecord())
            ->withAdapter(laravel_adapter()),
    );
}

add_action('mihratsiia_migration_register', 'recipes_register_migrations');
```

## run files written for Laravel

a plugin whose migrations were written for Laravel's migrator keeps the files as they are and gives its extension the adapter of the core. the adapter is handed what a runner does to a migration before calling it: here it points the connection at the database of WordPress, with the prefix of the site.

the plugin brings `illuminate/database` itself. a file of Laravel and one written for the core stand in one directory, and a migration with a `down()` is undone by a rollback.

a file of Laravel is run again as any migration is, so this one creates its table only where `hasTable()` finds none.

`recipes/laravel.php`:

```php
<?php

declare(strict_types=1);

namespace Recipes;

use Illuminate\Database\Capsule\Manager as Capsule;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel\Adapter;

/**
 * the adapter for the files the plugin wrote for laravel's migrator.
 * `illuminate/database` comes with the plugin;
 * its connection is pointed before every call of a migration
 */
function laravel_adapter(): Adapter
{
    return new Adapter(connect_capsule(...));
}

/**
 * points the connection of laravel at the database of wordpress,
 * with the prefix of the site the migration runs on
 */
function connect_capsule(): void
{
    global $wpdb;

    [$host, $port, $socket] = $wpdb->parse_db_host(DB_HOST)
        ?: [DB_HOST, null, null];

    $capsule = new Capsule();

    $capsule->addConnection([
        'driver'      => 'mysql',
        'host'        => $host,
        'port'        => $port ?? 3306,
        'unix_socket' => $socket ?? '',
        'database'    => DB_NAME,
        'username'    => DB_USER,
        'password'    => DB_PASSWORD,
        'charset'     => $wpdb->charset,
        'collation'   => $wpdb->collate,
        'prefix'      => $wpdb->prefix,
    ]);
    $capsule->setAsGlobal();
}
```

`recipes/migrations/site/2026_03_04_000001_create_bookmark_tags.php`:

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration {
    public function up(): void
    {
        if (Capsule::schema()->hasTable('recipes_bookmark_tags')) {
            return;
        }

        Capsule::schema()->create(
            'recipes_bookmark_tags',
            self::defineTable(...),
        );
    }

    public function down(): void
    {
        Capsule::schema()->dropIfExists('recipes_bookmark_tags');
    }

    private static function defineTable(Blueprint $table): void
    {
        $table->id();
        $table->string('name');
    }
};
```

## apply the migrations from PHP

the migrator of the process does from PHP what the commands do: it tells where the migrations stand and runs them. it reads the extensions once the theme is loaded, so it is asked from what runs later, here a command of WP-CLI that the plugin adds and the cron of the server runs.

`recipes/apply.php`:

```php
<?php

declare(strict_types=1);

namespace Recipes;

use Polunich\Mihratsiia\Core\Core;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator;
use WP_CLI;

/**
 * applies what is outstanding of the migrations of the plugin
 * on the installation, on the network and on this site,
 * and tells whether nothing is left
 */
function apply_migrations(Migrator $migrator): bool
{
    if (! $migrator->hasOutstanding('recipes', get_current_blog_id())) {
        return true;
    }

    $report = $migrator->migrate(['recipes']);

    return Conclusion::Success === $report->conclusion()
        && $report->isComplete();
}

/**
 * applies the migrations of recipes that are outstanding
 *
 * an error ends the command with exit code 1,
 * which the cron of the server reports
 */
function apply_command(): void
{
    if (! apply_migrations(Core::migrator())) {
        WP_CLI::error('a migration of recipes failed or is left outstanding');
    }

    WP_CLI::success('the migrations of recipes are applied');
}

// `wp recipes apply`, which the cron of the server runs:
// a command of WP-CLI runs once wordpress and the theme are loaded,
// when the migrator of the process is ready,
// and WP-CLI reads the help of the command from the docblock of its function
if (defined('WP_CLI') && WP_CLI && class_exists(WP_CLI::class)) {
    WP_CLI::add_command('recipes apply', apply_command(...));
}
```

## apply the migrations on every site after an update

the migrator migrates the site of its process and takes as long as that site does. a network has many, so code starts a job of them instead (`startMigrateRun()`, and `startCheck()` and `startRepair()` alike), which returns at once and serves no site: a null filter stands for every site WordPress does not block, and one as `['id' => ['@in' => [2, 3]]]` keeps some.

any process performs the job later, here an event of the cron of WordPress. `perform()` serves one site after another, each in a process of its own, until none is left or the time of its process is over: a job still running goes on from there in the next event. where an event ended before it scheduled the next, `wp mihratsiia job perform` takes the job to its end.

one process performs a job at a time. `performStep()` serves a single site, for code that has several processes of its own share a job, as many at a time as the job tells in `concurrency`.

`recipes/after-update.php`:

```php
<?php

declare(strict_types=1);

namespace Recipes;

use Polunich\Mihratsiia\Core\Core;
use Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException;
use Polunich\Mihratsiia\Core\Job\Domain\State;
use Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobControl;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator;

const PERFORM_JOB = 'recipes_perform_job';

/**
 * starts a migrate run of the plugin on every site and leaves it
 * to the cron of wordpress, so the request that asks for it waits for no site
 */
function start_on_every_site(Migrator $migrator): int
{
    $job = $migrator->startMigrateRun(null, ['recipes']);

    wp_schedule_single_event(time(), PERFORM_JOB, [$job->id]);

    return $job->id;
}

/**
 * serves the sites of the job this process has the time for,
 * and has the next event go on where sites are left
 */
function perform_job(JobControl $jobControl, int $jobId): void
{
    try {
        $isLeft = State::Running === $jobControl->perform($jobId)->state;
    } catch (PerformedElsewhereException) {
        // the next event sees whether the other process ended the job
        $isLeft = true;
    }

    if ($isLeft) {
        wp_schedule_single_event(
            time() + MINUTE_IN_SECONDS,
            PERFORM_JOB,
            [$jobId],
        );
    }
}

/**
 * the event of the cron, which performs the job
 * with the job control of its process
 */
function perform_scheduled_job(int $jobId): void
{
    perform_job(Core::jobControl(), $jobId);
}

add_action(PERFORM_JOB, __NAMESPACE__ . '\perform_scheduled_job');

/**
 * whether an update wordpress completed is one of this plugin:
 * wordpress names a plugin updated alone, and lists those updated together
 *
 * @param array<string, mixed> $update
 */
function is_of_this_plugin(array $update): bool
{
    return 'update' === ($update['action'] ?? null)
        && in_array(
            'recipes/recipes.php',
            (array) ($update['plugins'] ?? $update['plugin'] ?? []),
            true,
        );
}

/**
 * starts the job once wordpress completed an update of this plugin.
 * the request still runs the code of the version before,
 * so it starts the job alone: the event runs in a later request,
 * which loads the new migrations
 *
 * @param array<string, mixed> $update
 */
function start_after_update(object $upgrader, array $update): void
{
    if (is_of_this_plugin($update)) {
        start_on_every_site(Core::migrator());
    }
}

add_action(
    'upgrader_process_complete',
    __NAMESPACE__ . '\start_after_update',
    10,
    2,
);
```

```sh
wp mihratsiia job perform 12
```

## keep the migrations applied from the cron of the server

apart from a new site, which it migrates in the request that creates the site unless the filter `mihratsiia_migration_migrates_new_site` says otherwise, the core applies nothing on its own: a network that wants its migrations applied while nobody is there to do it runs the commands from the cron of its server, for example every night at three: `0 3 * * * cd /path/to/wordpress && wp mihratsiia migration migrate --all-sites --time-limit=300`. a command covers one network, that of `DOMAIN_CURRENT_SITE` in `wp-config.php` unless `--url` names a site of another: an installation of several networks runs it once for each.

`check` brings the counts the core keeps of each site up to date and applies nothing. once the tables of the core are made, a site checks itself too: as an administrator of the site opens a page of the admin, where the plugins or the theme changed since the last check or the code registers something else than it kept, and once an hour, by the event `mihratsiia_migration_check_site` of WP-Cron. WP-Cron runs the events of a site as somebody opens it, so the cron of the server is what checks a site nobody opens. the filter `mihratsiia_migration_checks_site_automatically` returning false leaves every check to an operator. until a site is checked, the network tells its check stale from the moment WordPress stored other plugins or another theme for it.

`migrate` applies what is outstanding on every site, and ends with exit code 1, which the cron reports, when a migration failed, a plugin or theme was refused, the lock is held elsewhere, a site was not reached, or a call of a site reached the time limit before it applied anything.

`--all-sites` leaves out the sites WordPress blocks, archived, spam or deleted, as WordPress does when it upgrades a network. their migrations wait until the site is open again, unless `--site-filter` or `--url` names it.

```sh
wp mihratsiia migration check --all-sites
wp mihratsiia migration migrate --all-sites --time-limit=300
wp mihratsiia migration migrate --site-filter='{"isArchived":{"@eq":true}}'
```

## be told when a migration fails

the core fires `mihratsiia_migration_failed` for each migration that fails, whether it was applied or undone, with the event as its one argument, which tells the way in `direction`. `mihratsiia_migration_run_finished` tells of a whole run, with its report. a listener must not throw: what it throws ends the run.

`recipes/failures.php`:

```php
<?php

declare(strict_types=1);

namespace Recipes;

use Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationFailed;

/**
 * a listener must not throw: what it throws ends the run it listens to
 */
function report_failure(MigrationFailed $event): void
{
    error_log(sprintf(
        'migration %s failed on %s: %s',
        $event->outcome->migrationId->label(),
        $event->outcome->target->label(),
        $event->exception->getMessage(),
    ));
}

add_action('mihratsiia_migration_failed', __NAMESPACE__ . '\report_failure');
```

## remove what the plugin made as it is deleted

WordPress loads `uninstall.php` alone as it deletes the plugin: the main file does not run. the file has the migrator forget the id of the extension first: the rows of its migrations on the installation, on every network and on every site, then its owner, so that the migrations run again where the plugin comes back. the forget does not wait for the lock: while a migrate run holds it, the forget throws, nothing is dropped, and WordPress keeps the plugin installed until the next try.

it removes what the plugin keeps on each site only where the forget was not refused: a refusal means code of another plugin or theme registers the id or owns it, and made that data. a drop that fails throws once the id is forgotten: the next try finds nothing to forget and drops what is left, and the plugin installed again instead runs its migrations over it, which the migrations of this plugin allow. on each site the record of the old runner goes first, or nothing of the site does: a record left beside a dropped table would have the baseline take the migration that made it for applied.

last, `Core::uninstall()` drops the tables of the core, which every plugin and theme that bundles the core shares, where `wp-config.php` defines `MIHRATSIIA_ALLOW_UNINSTALL` as `true`, exactly, and no other plugin, must-use plugin or theme whose migrations the ledger keeps is installed. it runs only once what the plugin keeps is gone, and only where the forget was not refused: code that registers the id or owns it would apply its migrations again over what it made. tables it keeps stay for the next plugin deleted that calls it, or for `wp mihratsiia uninstall`. it does not wait for the lock either: while a migrate run holds it, it throws, and WordPress runs `uninstall.php` again on the next try.

the file requires the autoloader Composer wrote, as WordPress loads it alone: once the theme has loaded, the copy of the core it registers boots at once where no other copy has. where no copy runs, as on a site below the PHP or the WordPress every copy requires, nothing is removed: the ledger would take the migrations for applied over data that is gone.

on a network the file visits every site of the installation, whichever network it is of, which takes longer the more sites there are.

`recipes/uninstall.php`:

```php
<?php

/**
 * what wordpress runs as it deletes the plugin, loading this file alone,
 * not the main file: the plugin removes what it keeps on each site,
 * then the tables of the core where no other code needs them
 */

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Core;

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// wordpress loads this file alone, so it requires the autoloader composer
// wrote: once the theme has loaded, the copy of the core the plugin bundles
// boots at once where no other copy has. where no copy runs, as on a site
// below the PHP or the wordpress every copy requires, nothing is removed:
// the rows the ledger keeps would take the migrations for applied over data
// that is gone
require_once __DIR__ . '/vendor/autoload.php';

if (! class_exists(Core::class)) {
    return;
}

// the ledger forgets the id first.
// a refusal means other code registers the id or owns it,
// and made what the plugin keeps,
// so it stays, and so do the tables of the core:
// without them that code would apply the migrations again over it.
// a lock another run holds, or any other failure,
// throws before anything is dropped, and the plugin stays installed
$report = Core::migrator()->forget('recipes', __DIR__ . '/recipes.php');

if ([] !== $report->refusals()) {
    return;
}

/**
 * removes what the plugin keeps on the current site
 */
function recipes_remove_site_data(): void
{
    global $wpdb;

    // the record of the old runner goes first, or nothing of the site does:
    // the plugin back would take what it lists for applied, so a drop
    // that fails below must leave no record of a migration whose table is gone.
    // `delete_option()` answers a failure as it answers an option
    // that is not there, so the table of options is asked
    delete_option('recipes_applied');

    $records = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE option_name = %s',
            $wpdb->options,
            'recipes_applied',
        ),
    );

    if ('0' !== $records) {
        throw new RuntimeException('cannot delete the option recipes_applied');
    }

    foreach (['recipes_bookmarks', 'recipes_bookmark_tags'] as $table) {
        $dropped = $wpdb->query(
            $wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . $table),
        );

        if (false === $dropped) {
            throw new RuntimeException($wpdb->last_error);
        }
    }

    delete_post_meta_by_key('_recipes_reviewed');
    delete_option('recipes_shared_since');
    delete_option('recipes_sharing');
    remove_role('bookmark_editor');
}

if (is_multisite()) {
    // each site of every network in turn,
    // which takes longer the more sites there are
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
        switch_to_blog((int) $siteId);

        try {
            recipes_remove_site_data();
        } finally {
            restore_current_blog();
        }
    }
} else {
    recipes_remove_site_data();
}

// the tables of the core go last, once nothing the plugin keeps is left,
// and only where `wp-config.php` allows it and no other code
// whose migrations they keep is installed: otherwise they stay
// for the next plugin deleted or for `wp mihratsiia uninstall`.
// a lock another run holds throws,
// and wordpress runs this file again on the next try
Core::uninstall(__DIR__ . '/recipes.php');
```
