# `RunState`

`Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState`

a row records a run as running or finished; abandoned is never recorded, it is read from the run's own lock (`Run::seenWithLock()`)

`enum RunState: string`

this enum is exhaustive, as [compatibility](../../compatibility.md) tells.

## cases

- `Running = 'running'`
- `Finished = 'finished'`
- `Abandoned = 'abandoned'`: left running by a process that died, or that a failure ended before it recorded its end: its own lock (`RunId::lockPurpose()`) is free, since the server frees it when the session ends and `HeldLock::run()` when the work throws
