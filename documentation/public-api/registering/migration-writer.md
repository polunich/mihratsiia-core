# `MigrationWriter`

`Polunich\Mihratsiia\Core\Migration\Domain\Creation\MigrationWriter`

writes the contents of a new migration file in a format of its own.

`interface MigrationWriter`

an adapter that implements it as well (`Extension::withAdapter()`) has the new files of its extension written in the format it reads; the files of every other extension are written in the core's own

## methods

### `contents()`

```php
contents(NewMigration $migration): string
```

the whole contents of the file, as they are kept

parameters:

- `$migration`, [`NewMigration`](../registering/new-migration.md)
