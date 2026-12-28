# `MigrationStarted`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationStarted`

a migration, or the undoing of one, began on its target, its row recorded running or rolling back

`final readonly class MigrationStarted`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)` $target`
- `readonly `[`Direction`](../hooks/direction.md)` $direction`

## methods

### `name()`

```php
MigrationStarted::name(): string
```
