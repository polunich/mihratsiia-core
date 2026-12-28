# `MigrationLogged`

`Polunich\Mihratsiia\Core\Migration\Domain\MigrationLogged`

a line a migration logged while it ran on its target, up or down

`final readonly class MigrationLogged`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)` $target`
- `readonly `[`Direction`](../hooks/direction.md)` $direction`
- `readonly string $message`

## methods

### `name()`

```php
MigrationLogged::name(): string
```
