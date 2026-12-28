# `RunFinished`

`Polunich\Mihratsiia\Core\Ledger\Domain\Events\RunFinished`

a run of any kind went to its end, recorded finished in the history, whatever it refused and whichever migrations failed in it, as its report tells: `MigrateReport`, `RollBackReport`, `RepairReport`, `HandOverReport` or `ForgetReport` by the kind. a run that a failure of the tables or of a listener cut short publishes none

`final readonly class RunFinished`

## properties

- `readonly `[`RunId`](../values/run-id.md)` $runId`
- `readonly `[`RunKind`](../history/run-kind.md)` $kind`
- `readonly `[`Report`](../running/report.md)` $report`

## methods

### `name()`

```php
RunFinished::name(): string
```
