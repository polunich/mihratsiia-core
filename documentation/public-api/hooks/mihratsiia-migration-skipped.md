# `mihratsiia_migration_skipped`

action

a `Conditional` migration that does not apply on its target now: the migrate run keeps the skip in its history and no row for the migration, so the next migrate run asks it again

## parameters

- `$event`, [`MigrationSkipped`](../hooks/migration-skipped.md): what happened
