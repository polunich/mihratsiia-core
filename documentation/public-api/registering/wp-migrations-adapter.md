# `WpMigrations\Adapter`

`Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations\Adapter`

runs files in the format of `deliciousbrains/wp-migrations` unchanged: `<yyyy>_<mm>_<dd>_<class>.php` declaring a class with `run()` and, where it can be undone, `rollback()`. the class is the one that runner takes for the file: the rest of the file name in camel case, `_` parting its words, in any namespace. it is looked for among the classes the file itself declares, where that runner takes the first class of the process whose name ends alike, which may be one of other code. nothing of that package is needed but by a file that extends its `AbstractMigration`: the plugin or theme of such a file keeps the package installed.

`final readonly class Adapter implements `[`Extensions\Adapter`](../registering/extensions-adapter.md)

as that runner, it makes the migration without arguments each time it calls it and loads `dbDelta()` first, opens no transaction, and takes a class without `rollback()` for one that cannot be undone. a file of that runner is run again as any migration is (`Migration`, `Reversible`), its `run()` after a migrate run that died midway and its `rollback()` after a rollback that died, so it guards what it creates and drops

## methods

### `adapt()`

```php
adapt(mixed $value, MigrationFile $file): Migration|Migration\Domain\Batched|null
```

a migration of that runner as one of this, reversible where its class has a `rollback()`; null for a file that declares no such class

parameters:

- `$file`, [`MigrationFile`](../registering/migration-file.md)

returns [`Migration`](../writing/migration.md)`|`[`Migration\Domain\Batched`](../writing/migration-domain-batched.md)`|null`
