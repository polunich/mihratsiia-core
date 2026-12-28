# `MigrationSkipped`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationSkipped`

a `Conditional` migration that does not apply on its target now: the migrate run keeps the skip in its history and no row for the migration, so the next migrate run asks it again

`final readonly class MigrationSkipped`

## properties

- `readonly `[`Outcome`](../running/outcome.md)` $outcome`

## methods

### `name()`

```php
MigrationSkipped::name(): string
```
