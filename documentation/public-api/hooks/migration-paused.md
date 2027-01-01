# `MigrationPaused`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationPaused`

a migration the time limit stopped between two of its steps, its cursor kept in its row: a `Batched` one that was applied, recorded paused until the next migrate run resumes it, or a `BatchedReversible` one that was undone, left rolling back until the migrate run that applied it is rolled back again

`final readonly class MigrationPaused`

## properties

- `readonly `[`Outcome`](../running/outcome.md)` $outcome`
- `readonly `[`Direction`](../hooks/direction.md)` $direction`

## methods

### `name()`

```php
MigrationPaused::name(): string
```
