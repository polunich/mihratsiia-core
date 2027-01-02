# quick start

## require the core

a plugin that brings migrations requires the core through Composer, as a library: `composer require polunich/mihratsiia-core` in its directory names it in `composer.json` and installs it in `vendor/`, which the plugin ships with its code.

each plugin and theme that brings migrations bundles a copy of the core, and the site runs the newest copy that any of them bundles and that it can run. the header of the main file names no other plugin: the core needs none.

`gallery/composer.json`:

```json
{
    "require": {
        "polunich/mihratsiia-core": "^1.0"
    }
}
```

`gallery/gallery.php`:

```php
<?php

/**
 * Plugin Name: gallery
 * Description: keeps albums in a table of its own
 * Version:     1.0.0
 */
```

## register the migrations

the main file requires the autoloader Composer wrote, which registers the copy of the core the plugin bundles. the plugin tells where its migration files are when the action `mihratsiia_migration_register` fires: it registers an extension under an id of its own, with its main file and the directory of the migrations of a site.

the migrations of that directory apply on every site the plugin is active on. a directory given as `installation` holds those that apply once for the whole installation, as a table every site shares, and one given as `network` those that apply once for each network of sites, as an option of the network. an installation has one network, or several where a plugin adds them; a single site counts as one network of one site.

`gallery/gallery.php`:

```php
declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Registry;

require_once __DIR__ . '/vendor/autoload.php';

function gallery_register_migrations(Registry $registry): void
{
    $registry->register(
        Extension::plugin(
            'gallery',
            __FILE__,
            site: __DIR__ . '/migrations/site',
        ),
    );
}

add_action('mihratsiia_migration_register', 'gallery_register_migrations');
```

## write the first migration

a migration is a PHP file that returns an object with the method `up()`. the file is named by a date, a number and a few words, `<yyyy>_<mm>_<dd>_<name>`, and the migrations of an extension apply in the order of their names, each once on a site.

`create` writes such a file with an empty `up()`, in the directory the plugin registered and under a name that comes after every migration it has. it takes the words of the name, and `--target-kind` where the plugin registered several directories.

a migration fails by throwing, or by a query of `$wpdb` that fails: from that query on, no query of the migration that may change data runs, and the migration fails. a query that may fail runs under `$wpdb->suppress_errors()`, as `dbDelta()` runs those it expects to fail.

what a migration stores is the same whoever starts the run: HTML is kept as the migration gives it, and a text is translated to the language the site is set to. a migration that stores what users wrote filters that itself, as by `wp_kses_post()`.

`up()` must be safe to run again: MySQL commits each change of a table's structure, as `CREATE TABLE`, `ALTER TABLE` or `DROP TABLE`, on its own, outside any transaction, so a migrate run cut off midway leaves part of the change behind, and the next migrate run applies the migration again. this one creates the table only where it does not exist.

`gallery/migrations/site/2026_01_01_000001_create_albums.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

return new class implements Migration {
    public function up(Context $context): void
    {
        global $wpdb;

        // a query that fails fails the migration
        $wpdb->query(
            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}gallery_albums (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                title varchar(191) NOT NULL,
                PRIMARY KEY (id)
            ) {$wpdb->get_charset_collate()}",
        );
    }
};
```

```sh
wp mihratsiia migration create gallery create_albums
```

## apply it

`status` shows the migration as pending on the site, and `migrate` applies whatever is outstanding. where there is no WP-CLI, the REST API and the public API do the same.

```sh
wp mihratsiia migration status
wp mihratsiia migration migrate
```

## add the next change

an applied file is not edited: the core keeps its checksum and tells when the file changed. the next change of the table is the next file, and the next migrate run applies it alone.

MySQL has no `IF NOT EXISTS` for a column, so this one adds the column only where `SHOW COLUMNS` finds none of its name.

`run list` lists the runs, and `outcome list` what each migration came to in one of them.

`gallery/migrations/site/2026_01_02_000001_add_album_covers.php`:

```php
<?php

declare(strict_types=1);

use Polunich\Mihratsiia\Core\Migration\Domain\Context;
use Polunich\Mihratsiia\Core\Migration\Domain\Migration;

return new class implements Migration {
    public function up(Context $context): void
    {
        global $wpdb;

        // mysql has no `ADD COLUMN IF NOT EXISTS`,
        // so the column is added where it is missing
        $found = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW COLUMNS FROM %i WHERE Field = %s',
                $wpdb->prefix . 'gallery_albums',
                'cover_id',
            ),
        );

        // a read that failed answers null too, as a missing column does:
        // the migration fails at that read,
        // and the change after it does not run
        if (null === $found) {
            $wpdb->query(
                "ALTER TABLE {$wpdb->prefix}gallery_albums"
                    . ' ADD COLUMN cover_id bigint unsigned NULL',
            );
        }

        $context->log('albums can hold a cover');
    }
};
```

```sh
wp mihratsiia migration create gallery add_album_covers
wp mihratsiia migration migrate
wp mihratsiia migration run list
```
