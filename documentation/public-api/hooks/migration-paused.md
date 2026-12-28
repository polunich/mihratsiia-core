# `MigrationPaused`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\MigrationPaused`

a `Batched` migration the time limit stopped between its steps, its row recorded paused at its cursor; the next migrate run resumes it

`final readonly class MigrationPaused`

## properties

- `readonly `[`Outcome`](../running/outcome.md)` $outcome`

## methods

### `name()`

```php
MigrationPaused::name(): string
```
