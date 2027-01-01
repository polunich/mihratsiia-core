# `mihratsiia_migration_paused`

action

a migration the time limit stopped between two of its steps, its cursor kept in its row: a `Batched` one that was applied, recorded paused until the next migrate run resumes it, or a `BatchedReversible` one that was undone, left rolling back until the migrate run that applied it is rolled back again

## parameters

- `$event`, [`MigrationPaused`](../hooks/migration-paused.md): what happened
