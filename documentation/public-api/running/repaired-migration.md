# `RepairedMigration`

`Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairedMigration`

a migration a repair realigned or marked deleted, on every target that applied it at once

`final readonly class RepairedMigration`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly int $targetCount`: how many targets the repair changed: the installation, the network and its sites
