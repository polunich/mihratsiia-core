# `AppliedMigration`

`Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\AppliedMigration`

a migration that a migrate run applied on a target, applied there still, which a rollback of the run would undo

`final readonly class AppliedMigration`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)` $target`
- `readonly `[`RunId`](../values/run-id.md)` $runId`
