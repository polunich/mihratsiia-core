# examples

## change a lot of data in steps

a change too long for one request implements `Batched` instead of `Migration`: the runner calls `step()` with the cursor the step before returned, until a step returns null. the cursor is kept after every step, so a migrate run that reached its time limit goes on from there the next time.

a cursor is a place in the data, such as the id of the last post done, and fails the migration past `Batched::MAXIMUM_CURSOR_BYTES`. a migration with more to carry from step to step keeps that in a table of its extension and returns the id of its row.

a step must be safe to run twice: this one marks the same posts again.

a migration that also implements `BatchedReversible` is undone in steps: a rollback calls `stepDown()` with null first, then with the cursor the step before returned. one that reached its time limit leaves the migration rolling back, and one whose step failed leaves it failed: either goes on from the last cursor once the same migrate run is rolled back again. a migrate run that comes first applies the migration again from its first step.

`recipes/migrations/site/2026_03_02_000001_mark_posts_reviewed.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Batched;
use Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;

return new class implements Batched, BatchedReversible {
    public function step(Context $context, ?string $cursor): ?string
    {
        $ids = self::postsAfter($cursor);

        foreach ($ids as $id) {
            update_post_meta($id, '_recipes_reviewed', '1');
        }

        return [] === $ids ? null : (string) end($ids);
    }

    public function stepDown(Context $context, ?string $cursor): ?string
    {
        $ids = self::postsAfter($cursor);

        foreach ($ids as $id) {
            delete_post_meta($id, '_recipes_reviewed');
        }

        return [] === $ids ? null : (string) end($ids);
    }

    /**
     * the ids of the next hundred posts: the cursor is the id of the last post
     * of the step before. a step run again takes the same posts again,
     * which changes nothing
     *
     * @return list<positive-int>
     */
    private static function postsAfter(?string $cursor): array
    {
        global $wpdb;

        /** @var list<positive-int> $ids */
        $ids = array_map(
            intval(...),
            $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts}"
                        . ' WHERE ID > %d ORDER BY ID LIMIT 100',
                    (int) $cursor,
                ),
            ),
        );

        return $ids;
    }
};
```

## make a migration that can be undone

a migration that also implements `Reversible` has a `down()`; one whose undoing takes too long for one request, a `Batched` one or not, implements `BatchedReversible` instead. `rollback` undoes one migrate run, its newest migration first, and only where every versioned migration of that migrate run can be undone. an undone migration is `rolled back` from then, and the next migrate run applies it again.

`down()` must be safe to run again, as `up()` is: where it failed, or a rollback was cut off before it recorded the result, the next rollback runs it again. this one drops the table only where it exists. a migrate run that comes before that rollback applies the migration again on top of what is left.

a rollback refuses a migration whose file changed since it was applied. where the change mends its `down()`, a migrate run applies the failed migration by the mended file, and a rollback of that migrate run undoes it.

with `--dry-run`, `rollback` lists the migrations it would undo, in its order, and why it would refuse, and undoes nothing. `RollbackControl::plan()` tells the same, and so do the relationships `rollbackMigrations` and `rollbackRefusals` of a migrate run and of a site in the REST API.

with `--job`, `rollback` undoes every migrate run of one job, as of a `migrate --all-sites`: first on each site the job changed, by a process of that site, then on the network and on the installation. it reads first what each site would undo, and where one refuses or does not answer it undoes nothing. in PHP, `RollbackControl::jobPlan()` tells what would be undone, and each call of `RollbackControl::startJobRollback()` starts the next job that undoes a part of it, until nothing is left, and refuses where the command would. in the REST API, `rollbackMigrations` and `rollbackRefusals` of each site of the job tell what is left to undo there.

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
wp mihratsiia migration rollback --dry-run
wp mihratsiia migration rollback
wp mihratsiia migration rollback --job=7 --dry-run
wp mihratsiia migration rollback --job=7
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

a migration that implements `Conditional` is asked `isApplicable()` before it runs. where it answers false the migration is skipped, and the next migrate run asks again; the history tells of the skip.

a skipped migration has the state `skipped` and is not outstanding. the status and the checks of a site ask `isApplicable()` as well, so it changes nothing and answers fast.

a `Batched` migration is asked no more once its first step ended: the next migrate run goes on from its cursor, so a condition on the data that its steps change does not leave that data half moved.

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

## wait for a migration of another plugin

a plugin whose migration reads or changes what another plugin made names the migration it needs, as `<extension id>/<migration name>`, where it registers its extension. a migrate run applies the needed one first, even where it was asked for the migrations of this plugin alone.

where the needed one is not applied and cannot be, as where it failed or no active plugin registers it, the migrate run refuses the migration that needs it and tells why. it waits with those after it in its extension, and the next migrate run asks again.

the condition of a migration is asked first, and one whose condition does not hold needs nothing: this one is skipped on a site without the other plugin.

a rollback refuses to undo a migration that an applied one needs, and names the run to roll back first. a repeatable migration that needs one stops no rollback.

where the other plugin does not know of this one, `withDependents()` tells the same from the needed side: which migrations of the other plugin have to wait for one of this plugin.

`recipes/migrations/site/2026_03_05_000001_bookmark_albums.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Conditional;
use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

return new class implements Migration, Conditional {
    public function isApplicable(Context $context): bool
    {
        // the gallery plugin is active on the site
        return false !== has_action(
            'mihratsiia_migration_register',
            'gallery_register_migrations',
        );
    }

    public function up(Context $context): void
    {
        global $wpdb;

        // an album that has its bookmark is left out
        $wpdb->query(
            "INSERT INTO {$wpdb->prefix}recipes_bookmarks (url)
            SELECT CONCAT('/albums/', album.id)
            FROM {$wpdb->prefix}gallery_albums album
            LEFT JOIN {$wpdb->prefix}recipes_bookmarks bookmark
                ON bookmark.url = CONCAT('/albums/', album.id)
            WHERE bookmark.id IS NULL",
        );
    }
};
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
require_once __DIR__ . '/failures.php';

function recipes_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'recipes',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withRemovedMigrations(
                site: ['2026_02_01_000001_create_notes' => '2.0.0'],
            )
            ->withDependencies([
                '2026_03_05_000001_bookmark_albums' => [
                    'gallery/2026_01_01_000001_create_albums',
                ],
            ])
            ->withAutomaticMigration()
            ->withManualMigrations(['2026_03_02_000001_mark_posts_reviewed'])
            ->withSeeds(site: __DIR__ . '/seeds/site')
            ->withBaseline(new OldRecord())
            ->withAdapter(laravel_adapter()),
    );
}

add_action('mihratsiia_migration_register', 'recipes_register_migrations');
```

```sh
wp mihratsiia migration migrate --extension=recipes --dry-run
```

## bring what another runner applied

a plugin that applied migrations with a runner of its own hands its record over as a `Baseline`: what the baseline lists is taken as applied and is not run here. it is read until the extension has rows of its own in the ledger, and never after.

the extension takes the baseline where the plugin registers it.

where that runner was Laravel's migrator or `deliciousbrains/wp-migrations`, the core reads the table it kept: `Laravel\Baseline` and `WpMigrations\Baseline` name it, by where it lies: `ofEachSite()` for a table of each site, `ofNetwork()` and `ofInstallation()` for one table under the base prefix of the database, each with the name of the table where it is not the one that runner makes. of its rows, those that name a migration the extension ships or declares removed are taken: such a table holds the migrations of other code too.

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
require_once __DIR__ . '/failures.php';

function recipes_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'recipes',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withRemovedMigrations(
                site: ['2026_02_01_000001_create_notes' => '2.0.0'],
            )
            ->withDependencies([
                '2026_03_05_000001_bookmark_albums' => [
                    'gallery/2026_01_01_000001_create_albums',
                ],
            ])
            ->withAutomaticMigration()
            ->withManualMigrations(['2026_03_02_000001_mark_posts_reviewed'])
            ->withSeeds(site: __DIR__ . '/seeds/site')
            ->withBaseline(new OldRecord())
            ->withAdapter(laravel_adapter()),
    );
}

add_action('mihratsiia_migration_register', 'recipes_register_migrations');
```

## stop shipping an old migration

a plugin that drops the file of an old migration declares it removed where it registers its extension, by the kind of target the migration was applied to: its name and the first version of the plugin without it. a site that applied the migration keeps its row, marked deleted, and needs no repair.

a site that gets the plugin after that has only the migrations that are left, so these have to make all that the plugin needs. the ledger keeps the removed one there as `replaced`.

a site updated from a version before the migration to one after it never applied it and lacks what it changed. a migrate run refuses the extension on that site, or on all of them where it was a migration of the network or of the installation, and names the version: install the last one before it, migrate, and update again.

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
require_once __DIR__ . '/failures.php';

function recipes_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'recipes',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withRemovedMigrations(
                site: ['2026_02_01_000001_create_notes' => '2.0.0'],
            )
            ->withDependencies([
                '2026_03_05_000001_bookmark_albums' => [
                    'gallery/2026_01_01_000001_create_albums',
                ],
            ])
            ->withAutomaticMigration()
            ->withManualMigrations(['2026_03_02_000001_mark_posts_reviewed'])
            ->withSeeds(site: __DIR__ . '/seeds/site')
            ->withBaseline(new OldRecord())
            ->withAdapter(laravel_adapter()),
    );
}

add_action('mihratsiia_migration_register', 'recipes_register_migrations');
```

## run files written for Laravel

a plugin whose migrations were written for Laravel's migrator keeps the files as they are and gives its extension the adapter of the core. the adapter is handed what a runner does to a migration before calling it: here it points the connection at the database of WordPress, with the prefix of the site.

the plugin brings `illuminate/database` itself. a file of Laravel and one written for the core stand in one directory, and a migration with a `down()` is undone by a rollback. `wp mihratsiia migration create` writes a new migration of the extension in the form of Laravel too, through the same adapter.

the adapter a plugin wrote for another format does the same once it implements `MigrationWriter`.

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

## let each site apply the migrations by itself

an extension registered with `withAutomaticMigration()` needs no operator after an update: the first request to a site that loads the new code applies its migrations before it is answered, be it made by a visitor, by a page of the admin or by a script. a request to the REST API of the core and a command of WP-CLI apply nothing unasked. on a network each site applies its own with the first request to it.

whoever made the request waits for the migrations. none starts past half the time a request may take, and the next request goes on from there. a batched migration, made for work that takes long, waits for a page of the admin that an administrator of the site opens, and goes on with the next one where the time ran out.

the migrations run as `wp_loaded` fires, with nobody signed in. what the plugin does before, as on `init`, and a request answered while another one applies them, still find the tables as they were: the code asks whether a new table or column is there before it relies on it.

a request that comes while the files of a release are being copied loads a part of them. as WordPress updates a plugin or a theme in use, it turns the plugin off or maintenance mode on, in which a site answers no request. a deployment that copies files over the old ones turns that mode on too, with `wp maintenance-mode activate`, or puts the release in place in one step.

OPcache may keep the code of the release before. the site has it read each migration file anew, which the setting `opcache.restrict_api` may forbid: a deployment to such a server resets OPcache before it lets requests in, and the error log tells where it is needed.

a migration that takes long or puts a load on the database is named in `withManualMigrations()` and waits for an operator, while those after it are applied. the code of the release does without it, and a later migration that relies on it names it in `withDependencies()` and waits with it. a site that is being created has no data yet, so the manual migrations of the site itself are applied there with the others.

a migration that failed, broke off or was rolled back is not tried again by itself: the extension waits there for an operator, who starts a migrate run. an extension that runs after another waits as well while the other one has migrations to apply that wait for an operator. a migration whose condition comes to hold later, with no change of the code, waits up to an hour, then for the next request.

an operator switches it off with the filter `mihratsiia_migration_migrates_site_automatically`, for one extension or for all, and cannot switch it on: only the plugin knows that its migrations can be applied with no operator there. the status tells of each migration whether the site applies it by itself.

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
require_once __DIR__ . '/failures.php';

function recipes_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'recipes',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withRemovedMigrations(
                site: ['2026_02_01_000001_create_notes' => '2.0.0'],
            )
            ->withDependencies([
                '2026_03_05_000001_bookmark_albums' => [
                    'gallery/2026_01_01_000001_create_albums',
                ],
            ])
            ->withAutomaticMigration()
            ->withManualMigrations(['2026_03_02_000001_mark_posts_reviewed'])
            ->withSeeds(site: __DIR__ . '/seeds/site')
            ->withBaseline(new OldRecord())
            ->withAdapter(laravel_adapter()),
    );
}

add_action('mihratsiia_migration_register', 'recipes_register_migrations');
```

```sh
wp mihratsiia migration status --fields=migration_name,state,is_automatic
```

## run files written for wp-migrations

a plugin whose migrations were written for `deliciousbrains/wp-migrations` keeps the files as they are and gives its extension the adapter of the core for them: a file named `<yyyy>_<mm>_<dd>_<class>.php` declares that class, with `run()` and, where it can be undone, `rollback()`. the baseline beside it tells what that runner applied on each site.

such a file extends `AbstractMigration` of that package, so the plugin keeps the package among its requirements for as long as it ships such files, and no longer starts its runner: the adapter loads `dbDelta()` before it calls a migration, as that runner did.

a file of that runner is run again as any migration is, so this one makes its table with `dbDelta()`, which changes nothing of a table that matches its description already. a new migration of the extension is a file of the core.

`newsletter/newsletter.php`:

```php
declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations\Adapter;
use Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations\Baseline;

require_once __DIR__ . '/vendor/autoload.php';

function newsletter_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'newsletter',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withAdapter(new Adapter())
            ->withBaseline(Baseline::ofEachSite()),
    );
}

add_action('mihratsiia_migration_register', 'newsletter_register_migrations');
```

`newsletter/migrations/site/2025_11_03_CreateSubscribersTable.php`:

```php
<?php

declare(strict_types=1);

use DeliciousBrains\WPMigrations\Database\AbstractMigration;

class CreateSubscribersTable extends AbstractMigration
{
    public function run(): void
    {
        global $wpdb;

        dbDelta(
            "CREATE TABLE {$wpdb->prefix}newsletter_subscribers (
            id bigint(20) NOT NULL auto_increment,
            email varchar(190) NOT NULL,
            PRIMARY KEY  (id)
            ) {$this->get_collation()};",
        );
    }

    public function rollback(): void
    {
        global $wpdb;

        $wpdb->query(
            "DROP TABLE IF EXISTS {$wpdb->prefix}newsletter_subscribers",
        );
    }
}
```

## leave the old runner

once the baseline is taken, the plugin has no use for what the old runner kept, and an ordinary migration removes it. the release that brings the baseline may bring that migration too: the first migrate run of a network records what the old runner applied on every site before it applies anything, so a site keeps it after the rows of that runner are gone.

the table of the old runner is shared: every plugin of the site that ran it keeps its rows there. so the migration deletes the rows of its own plugin, by the names it lists and by no pattern, and leaves the table: another plugin may write its row between a look at an empty table and its drop. a site made since has no such table, and nothing to leave.

a table above the sites, one that `ofNetwork()` or `ofInstallation()` names, is one for every network of the installation. its rows go only after each network had its first migrate run: a network that comes later finds no record and applies every migration again.

`newsletter/migrations/site/2026_04_01_000001_leave_old_runner.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

return new class implements Migration {
    /**
     * the migrations of this plugin that the old runner applied.
     * other code of the site may keep rows of its own in the same table,
     * so only the rows of these names are deleted, and the table stays
     */
    private const array APPLIED_MIGRATIONS = [
        '2025_11_03_CreateSubscribersTable',
    ];

    public function up(Context $context): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'dbrns_migrations';
        $found = $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)),
        );

        // a site made since the plugin left the old runner has no such table
        if (null === $found) {
            return;
        }

        foreach (self::APPLIED_MIGRATIONS as $name) {
            $wpdb->delete($table, ['name' => $name]);
        }
    }
};
```

## apply the migrations from PHP

PHP does what the commands do: the reader of the status tells where the migrations stand, and the migrator of the process runs them. both read the extensions once the theme is loaded, so they are asked from what runs later, here a command of WP-CLI that the plugin adds and the cron of the server runs.

the migrator migrates the site of its process and takes as long as that site does. a network has many, so code starts a job of them instead (`startMigrateRun()`, and `startCheck()` and `startRepair()` alike), which returns at once and serves no site: a null filter stands for every site WordPress does not block, and one as `['id' => ['@in' => [2, 3]]]` keeps some.

any process performs the job later: `Core::jobControl()->perform()` serves one site after another, each in a process of its own, until none is left or the time of its process is over, and a job still running goes on from there in the next call. `wp mihratsiia job perform` does the same.

one process performs a job at a time. `performStep()` serves a single site, for code that has several processes of its own share a job, as many at a time as the job tells in `concurrency`.

`recipes/apply.php`:

```php
<?php

declare(strict_types=1);

namespace Recipes;

use Polunich\Mihratsiia\Core\Core;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator;
use Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusReader;
use WP_CLI;

/**
 * applies what is outstanding of the migrations of the plugin
 * on the installation, on the network and on this site,
 * and tells whether nothing is left
 */
function apply_migrations(StatusReader $status, Migrator $migrator): bool
{
    if (! $status->hasOutstanding('recipes', get_current_blog_id())) {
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
    if (! apply_migrations(Core::statusReader(), Core::migrator())) {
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

```sh
wp mihratsiia job perform 12
```

## keep the migrations applied from the cron of the server

an operator applies what no site applies by itself: the migrations of an extension registered without `withAutomaticMigration()`, those named manual, and those of a site nobody opens. a network that wants them applied while nobody is there to do it runs the commands from the cron of its server, for example every night at three: `0 3 * * * cd /path/to/wordpress && wp mihratsiia migration migrate --all-sites --time-limit=300`. a command covers one network, that of `DOMAIN_CURRENT_SITE` in `wp-config.php` unless `--url` names a site of another: an installation of several networks runs it once for each.

a new site is migrated in the request that creates it, whatever its extensions declare, unless the filter `mihratsiia_migration_migrates_new_site` returns false.

`check` brings the counts the core keeps of each site up to date and applies nothing. once the tables of the core are made, a site checks itself too: as an administrator of the site opens a page of the admin where the code registers something else than the last check kept, or where a plugin or a theme changed since. the filter `mihratsiia_migration_checks_site_automatically` returning false leaves every check to an operator, and does not stop what the site applies by itself. until a site is checked, the network tells its check stale from the moment WordPress stored other plugins or another theme for it, or ended an update of any.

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

## fill the tables with data for development

a seed is a file that writes data for development, a demonstration or tests. it returns a `Seed`, whose `run()` fills one target, and lies in a directory the extension names with `withSeeds()`. the seeds of a target run in the order of their names.

nothing runs a seed by itself, neither a migrate run nor a new site: an operator asks for it with `wp mihratsiia seed run`, and code with `Core::seeder()`, as a test of the plugin that needs rows does. data that every site needs is no seed: a repeatable migration writes it.

the seeds wait until every migration of the extension is applied, since they write to the tables it makes. a seed that fails stops its extension and those that run after it, and `wp mihratsiia seed outcome list` tells why.

every run runs the seeds from their start, so a seed is safe to repeat: this one adds a bookmark only where none has its address. one too long for a request returns the `Batched` of the seeds and is run in steps, as a migration is.

on production the command asks before it runs, and `Seeder::run()` refuses unless it is told `isProductionConfirmed: true`. WordPress takes a site for production where `WP_ENVIRONMENT_TYPE` is not set, so the machine of a developer sets it to `local`.

`recipes/seeds/site/bookmarks.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Seed\Domain\Context;
use Polunich\Mihratsiia\Core\Seed\Domain\Seed;

return new class implements Seed {
    private const array URLS = [
        '/recipes/pancakes',
        '/recipes/borscht',
        '/recipes/apple-pie',
    ];

    public function run(Context $context): void
    {
        global $wpdb;

        foreach (self::URLS as $url) {
            // a bookmark an earlier run added is left as it is
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->prefix}recipes_bookmarks (url)
                SELECT %s FROM DUAL WHERE NOT EXISTS (
                    SELECT 1 FROM {$wpdb->prefix}recipes_bookmarks
                    WHERE url = %s
                )",
                $url,
                $url,
            ));
        }

        $context->log(sprintf('%d bookmarks', count(self::URLS)));
    }
};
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
require_once __DIR__ . '/failures.php';

function recipes_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'recipes',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        )
            ->withRemovedMigrations(
                site: ['2026_02_01_000001_create_notes' => '2.0.0'],
            )
            ->withDependencies([
                '2026_03_05_000001_bookmark_albums' => [
                    'gallery/2026_01_01_000001_create_albums',
                ],
            ])
            ->withAutomaticMigration()
            ->withManualMigrations(['2026_03_02_000001_mark_posts_reviewed'])
            ->withSeeds(site: __DIR__ . '/seeds/site')
            ->withBaseline(new OldRecord())
            ->withAdapter(laravel_adapter()),
    );
}

add_action('mihratsiia_migration_register', 'recipes_register_migrations');
```

```sh
wp mihratsiia seed create recipes bookmarks
wp mihratsiia seed run --extension=recipes
wp mihratsiia seed run --extension=recipes --all-sites --yes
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
