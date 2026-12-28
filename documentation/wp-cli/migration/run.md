# `wp mihratsiia migration run`

reads the runs of the history

a run is one step of a job that changed the ledger, or set out to: a migrate run, a repair, a rollback, a hand-over or a forget. the history keeps it as long as its job, which `wp mihratsiia job delete` deletes

## commands

- [`wp mihratsiia migration run list`](run/list.md): lists the runs the history keeps
- [`wp mihratsiia migration run get`](run/get.md): shows one run
