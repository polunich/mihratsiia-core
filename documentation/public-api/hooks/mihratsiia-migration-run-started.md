# `mihratsiia_migration_run_started`

action

a run of any kind began, recorded in the history, which tells by its id who asked for it and in what job. a check is no run; a rollback that finds no migrate run to undo and a repair of an empty ledger record none

## parameters

- `$event`, [`RunStarted`](../hooks/run-started.md): what happened
