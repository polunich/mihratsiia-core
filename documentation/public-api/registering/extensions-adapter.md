# `Extensions\Adapter`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Adapter`

runs a migration file written for another runner, unchanged.

`interface Adapter`

one that implements `MigrationWriter` as well writes the new files of its extension in the format it reads

## methods

### `adapt()`

```php
adapt(mixed $value, MigrationFile $file): Migration|Batched|null
```

reads what a migration file returned as a migration of this runner

parameters:

- `$value`, `mixed`: what the file returned when it was required
- `$file`, [`MigrationFile`](../registering/migration-file.md)

returns [`Migration`](../writing/migration.md)`|`[`Batched`](../writing/migration-domain-batched.md)`|null`: the migration in this runner's terms, null when the value is not of the format this adapter knows
