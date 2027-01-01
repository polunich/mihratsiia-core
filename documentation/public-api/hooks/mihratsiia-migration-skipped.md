# `mihratsiia_migration_skipped`

action

a `Conditional` migration that does not apply on its target now: the migrate run keeps the skip and leaves the row of the migration, if it has one, as it was, and the next migrate run asks it again

## parameters

- `$event`, [`MigrationSkipped`](../hooks/migration-skipped.md): what happened
