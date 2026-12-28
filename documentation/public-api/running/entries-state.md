# `Entries\State`

`Polunich\Mihratsiia\Core\Ledger\Domain\Entries\State`

where one migration stands on one target. a row of the ledger records some of the states; `Pending`, `Outdated` and `Missing` are read from the file beside the row or its absence. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum State: string`

## cases

- `Pending = 'pending'`: no row: the migration was never applied here
- `Running = 'running'`: applying now; found under the lock, it is a migrate run that died, and the migration is outstanding
- `Paused = 'paused'`: a `Batched` migration stopped by the time limit; the next migrate run resumes at its cursor
- `Applied = 'applied'`
- `RollingBack = 'rolling back'`: undoing now: a rollback marks the row before `down()` runs and removes it after. found under the lock, it is a rollback that died, `down()` may have run in part, and the migration is outstanding: the next rollback of its run runs `down()` again, and the next migrate run applies it again
- `Failed = 'failed'`: the last attempt threw; the message is kept and the next migrate run tries again
- `Deleted = 'deleted'`: applied once, its file gone since, and `repair` told so; kept as history. a file of that name appearing again is a new migration
- `Baseline = 'baseline'`: recorded as applied without running, for a database that already had the change
- `Outdated = 'outdated'`: a repeatable migration applied here whose file changed since, which a migrate run applies again
- `Missing = 'missing'`: a row whose file is gone, which `repair` has not marked deleted

## methods

### `isApplied()`

```php
isApplied(): bool
```

whether a row in the state says the migration is applied
