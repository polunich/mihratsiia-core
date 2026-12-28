# `mihratsiia_migration_run_finished`

action

a run of any kind went to its end, recorded finished in the history, whatever it refused and whichever migrations failed in it, as its report tells: `MigrateReport`, `RollBackReport`, `RepairReport`, `HandOverReport` or `ForgetReport` by the kind. a run that a failure of the tables or of a listener cut short publishes none

## parameters

- `$event`, [`RunFinished`](../hooks/run-finished.md): what happened
