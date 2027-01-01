# testing

## keep two suites

what a migration does to its tables is known only once a database ran it, and the rest of a plugin is tested faster without one. so the tests are two suites: one that loads neither WordPress nor a database, and one that applies the migrations to a database of its own.

`vendor/bin/phpunit` runs the first, and `vendor/bin/phpunit --testsuite integration` the second. each runs in a process of its own: the first loads the classes of the copy of the core the plugin bundles, while WordPress chooses the newest copy there is.

`guestbook/composer.json`:

```json
{
    "require": {
        "polunich/mihratsiia-core": "^1.0"
    },
    "require-dev": {
        "phpunit/phpunit": "^12.5",
        "roots/wordpress-no-content": "^6.8 || ^7.0",
        "wp-phpunit/wp-phpunit": "^6.8 || ^7.0",
        "yoast/phpunit-polyfills": "^4.0"
    },
    "autoload": {
        "psr-4": {
            "Guestbook\\": "source/"
        }
    }
}
```

`guestbook/phpunit.xml.dist`:

```
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         defaultTestSuite="unit">
    <testsuites>
        <testsuite name="unit" bootstrap="tests/Unit/bootstrap.php">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="integration" bootstrap="tests/Integration/bootstrap.php">
            <directory>tests/Integration</directory>
        </testsuite>
    </testsuites>
</phpunit>
```

## test without WordPress

the classes of the core load once WordPress has chosen a copy of it. a test without WordPress requires `testing.php` of the package, which loads them and starts nothing: `Core` hands out no migrator there, and `MigrationCall` calls no migration.

this test reads each migration file as the core does, so a file that returns nothing or does not parse is found before a site finds it.

`guestbook/tests/Unit/bootstrap.php`:

```php
<?php

declare(strict_types=1);

// `vendor/autoload.php` registers the copy of the core and loads no class
// of it, which wordpress does once it chose the copy that runs
require_once dirname(__DIR__, 2)
    . '/vendor/polunich/mihratsiia-core/testing.php';
```

`guestbook/tests/Unit/MigrationFilesTest.php`:

```php
<?php

declare(strict_types=1);

namespace Guestbook\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

final class MigrationFilesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function files(): iterable
    {
        $files = glob(dirname(__DIR__, 2) . '/migrations/site/*.php') ?: [];

        foreach ($files as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('files')]
    public function aFileReturnsAMigration(string $file): void
    {
        self::assertInstanceOf(Migration::class, require $file);
    }
}
```

## stand in for the migrator

`Migrator`, `StatusReader` and `JobControl` are final classes and implement no interface, so no test double takes their place. the plugin states what it asks of its migrations in an interface of its own, with one class that asks the core.

the code of the plugin is handed the interface, and its test a stub of it. what the plugin asks of a job goes behind such an interface in the same way.

`guestbook/source/Migrations.php`:

```php
<?php

declare(strict_types=1);

namespace Guestbook;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;

/**
 * what the guestbook asks of its migrations
 */
interface Migrations
{
    /**
     * applies the outstanding ones on this site
     */
    public function apply(): Conclusion;
}
```

`guestbook/source/CoreMigrations.php`:

```php
<?php

declare(strict_types=1);

namespace Guestbook;

use Override;
use Polunich\Mihratsiia\Core\Core;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;

/**
 * the migrations of the guestbook as the core applies them
 */
final readonly class CoreMigrations implements Migrations
{
    #[Override]
    public function apply(): Conclusion
    {
        return Core::migrator()->migrate(['guestbook'])->conclusion();
    }
}
```

`guestbook/source/Update.php`:

```php
<?php

declare(strict_types=1);

namespace Guestbook;

use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;

/**
 * brings the guestbook up to date and tells what came of it
 */
final readonly class Update
{
    public function __construct(private Migrations $migrations) {}

    public function run(): string
    {
        return match ($this->migrations->apply()) {
            Conclusion::Success => 'the guestbook is up to date',
            Conclusion::Warning => 'the guestbook is up to date, with warnings',
            Conclusion::Error   => 'the guestbook could not be updated',
        };
    }
}
```

`guestbook/tests/Unit/UpdateTest.php`:

```php
<?php

declare(strict_types=1);

namespace Guestbook\Tests\Unit;

use Guestbook\Migrations;
use Guestbook\Update;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;

final class UpdateTest extends TestCase
{
    #[Test]
    #[TestWith([Conclusion::Success, 'the guestbook is up to date'])]
    #[TestWith([
        Conclusion::Warning,
        'the guestbook is up to date, with warnings',
    ])]
    #[TestWith([Conclusion::Error, 'the guestbook could not be updated'])]
    public function tellsWhatCameOfTheMigrations(
        Conclusion $conclusion,
        string $told,
    ): void {
        $migrations = $this->createStub(Migrations::class);
        $migrations->method('apply')->willReturn($conclusion);

        self::assertSame($told, new Update($migrations)->run());
    }
}
```

## apply the migrations to a test database

the second suite loads WordPress through its test library and applies the migrations once, before the first test, by the class of the plugin that asks the core. the plugin is named in `active_plugins`: its migrations apply where it is active, and a plugin whose main file is only required is not.

the test library installs WordPress again on every run and drops the tables of WordPress alone. the record of the core and the tables of the plugin would stay, and the next run would find every migration applied, or altered where its file changed. so the bootstrap drops them as well.

`guestbook/tests/Integration/bootstrap.php`:

```php
<?php

declare(strict_types=1);

use Guestbook\CoreMigrations;
use Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion;

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');

require_once getenv('WP_PHPUNIT__DIR') . '/includes/functions.php';

/**
 * drops the tables the last run left, those of the core and of the plugin:
 * the installer of the test library drops those of wordpress alone
 */
function guestbook_drop_tables(): void
{
    global $wpdb;

    $tables = $wpdb->get_col(
        $wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($wpdb->base_prefix) . '%',
        ),
    );

    // the tables of the core tie their rows together by foreign keys
    $wpdb->query('SET foreign_key_checks = 0');

    // a server may list a table in lower case, whatever its prefix
    $left = array_udiff($tables, $wpdb->tables(), strcasecmp(...));

    foreach ($left as $table) {
        $wpdb->query($wpdb->prepare('DROP TABLE %i', $table));
    }

    $wpdb->query('SET foreign_key_checks = 1');
}

// before the core loads, which looks for its tables
tests_add_filter('muplugins_loaded', 'guestbook_drop_tables');

// the migrations of a plugin apply where the plugin is active,
// and a plugin whose main file is only required is not
$GLOBALS['wp_tests_options'] = [
    'active_plugins' => ['guestbook/guestbook.php'],
];

require_once getenv('WP_PHPUNIT__DIR') . '/includes/bootstrap.php';

if (Conclusion::Success !== new CoreMigrations()->apply()) {
    throw new RuntimeException('the migrations of the guestbook failed');
}
```

`guestbook/tests/Integration/wp-tests-config.php`:

```php
<?php

declare(strict_types=1);

define('ABSPATH', dirname(__DIR__, 2) . '/vendor/roots/wordpress-no-content/');

// the directory the plugin lies in, so that wordpress finds it by its name
define('WP_PLUGIN_DIR', dirname(__DIR__, 3));

// a database of the tests alone: each run drops its tables
define('DB_NAME', getenv('WP_TESTS_DB_NAME') ?: 'guestbook_tests');
define('DB_USER', getenv('WP_TESTS_DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('WP_TESTS_DB_PASSWORD') ?: '');
define('DB_HOST', getenv('WP_TESTS_DB_HOST') ?: 'localhost');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'guestbook');
define('WP_PHP_BINARY', 'php');

$table_prefix = 'wptests_';
```

## run one migration on rows of the test

a migration that changes rows is tested on rows the test wrote. the test makes a context for the target with `MigrationContext`, and `MigrationCall::run()` calls `up()` in it as a migrate run does, at the site of the target. the test reads the lines the migration logged from that context.

nothing of such a call is recorded: no row of the ledger, no run, and no lock is taken, so `wp mihratsiia migration status` tells nothing of it.

where a query of the migration fails, so does the call, as the migration does in a run: `MigrationCall::run()` throws a `QueryFailedException` that tells the error of the database and the query, and the test fails. a second call of `up()` shows whether the migration is safe to run again, as it runs after a migrate run cut off midway: a `CREATE TABLE` of a table that is there throws.

a test that creates or changes a table extends `TestCase` of PHPUnit and not `WP_UnitTestCase`: that one turns each `CREATE TABLE` into a table of the connection alone and wraps the test in a transaction, which the database commits at the first `ALTER TABLE`.

`guestbook/tests/Integration/MigrationsTest.php`:

```php
<?php

declare(strict_types=1);

namespace Guestbook\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target;
use Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId;
use Polunich\Mihratsiia\Core\Testing\MigrationCall;
use Polunich\Mihratsiia\Core\Testing\MigrationContext;

final class MigrationsTest extends TestCase
{
    protected function setUp(): void
    {
        global $wpdb;

        $wpdb->query("DELETE FROM {$wpdb->prefix}guestbook_entries");
    }

    #[Test]
    public function theTableIsCreatedOnceAndKeepsItsEntries(): void
    {
        self::write('lovely place');

        $context = MigrationContext::of(
            Target::site(new SiteId(get_current_blog_id())),
        );
        MigrationCall::run(
            $context,
            self::migration('2026_04_01_000001_create_entries')->up(...),
        );

        self::assertSame(['lovely place'], self::entries());
    }

    #[Test]
    public function theEmptyEntriesAreRemovedAndCounted(): void
    {
        self::write('');
        self::write('lovely place');

        $context = MigrationContext::of(
            Target::site(new SiteId(get_current_blog_id())),
        );
        MigrationCall::run(
            $context,
            self::migration('2026_04_02_000001_remove_empty_entries')->up(...),
        );

        self::assertSame(['lovely place'], self::entries());
        self::assertSame(['removed empty entries: 1'], $context->messages());
    }

    private static function migration(string $name): Migration
    {
        return require dirname(__DIR__, 2) . "/migrations/site/{$name}.php";
    }

    private static function write(string $message): void
    {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'guestbook_entries',
            ['message' => $message],
        );
    }

    /**
     * @return list<string>
     */
    private static function entries(): array
    {
        global $wpdb;

        return $wpdb->get_col(
            "SELECT message FROM {$wpdb->prefix}guestbook_entries",
        );
    }
}
```
