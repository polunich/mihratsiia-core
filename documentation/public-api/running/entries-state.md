# `Entries\State`

`Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State`

where one migration stands on one target. a row of the ledger records some of the states; `Pending`, `Outdated` and `Missing` are read from the file beside the row or its absence, and `Skipped` from the condition of the migration. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum State: string`

## cases

- `Pending = 'pending'`: no row: the migration was never applied here
- `Running = 'running'`: applying now; found under the lock, it is a migrate run that died, and the migration is outstanding
- `Paused = 'paused'`: a `Batched` migration stopped by the time limit; the next migrate run resumes at its cursor
- `Applied = 'applied'`
- `RollingBack = 'rolling back'`: undoing now: a rollback marks the row so before `down()` runs, and `RolledBack` after, or `Failed` where it threw. found under the lock, it is a rollback that died, or one its time limit stopped between the steps of a `BatchedReversible` migration. the migration may be undone in part and is outstanding: the next rollback of its run runs `down()` again, or goes on at the cursor of the steps, and the next migrate run applies it again from its start
- `RolledBack = 'rolled back'`: undone whole by a rollback, so nothing of it is left here: the next migrate run applies it, whatever its file holds then. its file gone, there is nothing to apply and nothing to repair
- `Failed = 'failed'`: the last attempt threw; the message is kept, and the next migrate run applies the migration. where the attempt was a rollback, the next rollback of the same run may undo it instead, as `RollingBack` tells: `down()` runs again, or its steps go on at their cursor
- `Deleted = 'deleted'`: applied once, its file gone since: marked so by `repair`, or declared removed by the extension (`Extension::withRemovedMigrations()`); kept as history. a file of that name appearing again is a new migration
- `Replaced = 'replaced'`: never applied here: its extension had removed it before it came to the target, where what the extension ships stands in for it
- `Baseline = 'baseline'`: recorded as applied without running, for a database that already had the change
- `Outdated = 'outdated'`: a repeatable migration applied here whose file changed since, which a migrate run applies again
- `Skipped = 'skipped'`: a `Conditional` migration a migrate run would reach, whose condition does not hold here: the run passes over it, so it is not outstanding, and each run asks the condition again
- `Missing = 'missing'`: a row whose file is gone with nothing to account for it: `repair` did not mark it deleted, the extension does not declare it removed, and no rollback undid it

## methods

### `isApplied()`

```php
isApplied(): bool
```

whether a row in the state says the migration is applied
