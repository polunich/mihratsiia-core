# `RunCounts`

`Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\RunCounts`

what runs came to: one run, those of a job on one site of it, or those of a job summed over its sites

`final readonly class RunCounts`

## properties

- `readonly int $changedCount`: what the runs changed: the migrations applied by a migrate run, realigned, marked deleted or forgotten by a repair, undone by a rollback or forgotten by a forget, and the owner a hand-over recorded or handed over, or a forget dropped
- `readonly int $failedCount`: the migrations that failed, or whose undoing did
- `readonly int $refusalCount`: the extensions and migrations refused

## methods

### `conclusion()`

```php
conclusion(): Conclusion
```

an error where a migration failed, a warning where an extension or a migration was refused, a success otherwise

returns [`Conclusion`](../jobs/conclusion.md)
