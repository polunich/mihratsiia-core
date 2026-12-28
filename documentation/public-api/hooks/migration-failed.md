# `MigrationFailed`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationFailed`

a migration, or the undoing of one, threw on its target, its row recorded failed

`final readonly class MigrationFailed`

## properties

- `readonly `[`Outcome`](../running/outcome.md)` $outcome`
- `readonly `[`Direction`](../hooks/direction.md)` $direction`
- `readonly Throwable $exception`

## methods

### `name()`

```php
MigrationFailed::name(): string
```
