# `Laravel\Adapter`

`Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel\Adapter`

runs files in laravel's format unchanged: `<timestamp>_<name>.php` returning an instance of `Illuminate\Database\Migrations\Migration` with `up()` and, where it can be undone, `down()`. the class is named as a string, so the core never loads illuminate itself; the files bring it with the plugin or theme they belong to.

`final readonly class Adapter implements `[`Extensions\Adapter`](../registering/extensions-adapter.md)

as laravel's migrator, it skips a migration whose `shouldRun()` answers false (`Conditional`). it opens no transaction: laravel wraps a migration only where the schema grammar supports transactional DDL, which mysql's and mariadb's do not. so a file of laravel is run again as any migration is (`Migration`, `Reversible`), its `up()` after a migrate run that died midway and its `down()` after a rollback that died, and it guards what it creates and drops: `hasTable()` and `hasColumn()` of the schema builder, `dropIfExists()`.

whatever a runner did to a migration before calling it, such as pointing it at a connection, goes into `$prepare`, called before every `up()`, `down()` and `shouldRun()`

## methods

### `__construct()`

```php
new Laravel\Adapter((Closure(object, Context): void)|null $prepare = null)
```

parameters:

- `$prepare`, `(Closure(object, `[`Context`](../writing/context.md)`): void)|null`: is given the migration and the context it is about to run in

### `adapt()`

```php
adapt(mixed $value, MigrationFile $file): Migration|Batched|null
```

a migration of laravel as one of this runner, reversible where it has a `down()`; null for anything else a file returns

parameters:

- `$file`, [`MigrationFile`](../registering/migration-file.md)

returns [`Migration`](../writing/migration.md)`|`[`Batched`](../writing/batched.md)`|null`
