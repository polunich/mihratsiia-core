# `RunStarted`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\RunStarted`

a run of any kind began, recorded in the history, which tells by its id who asked for it and in what job. a check is no run; a rollback that finds no migrate run to undo and a repair of an empty ledger record none

`final readonly class RunStarted`

## properties

- `readonly `[`RunId`](../values/run-id.md)` $runId`
- `readonly `[`RunKind`](../history/run-kind.md)` $kind`

## methods

### `name()`

```php
RunStarted::name(): string
```
