# `MigrationRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\MigrationRecord`

where one migration stands on one target, read once, as the REST API and `wp mihratsiia migration status` show it

`final readonly class MigrationRecord`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)` $target`
- `readonly `[`Entries\State`](../running/entries-state.md)` $state`
- `readonly `[`ChecksumState`](../running/checksum-state.md)`|null $checksum`: whether an applied migration still matches its file; null while no row froze the checksum, and for a repeatable migration whose file changed, which `State::Outdated` tells
- `readonly bool $isOutstanding`: whether a migrate run would apply it: its file is on disk, and it is not applied, as one marked deleted whose file is back, or is repeatable and changed since, and its condition holds (`Conditional`)
- `readonly bool $isAutomatic`: whether a site applies it with no operator asking for it: the extension switched that on (`Extension::withAutomaticMigration()`), the operator left it on, and the migration is not manual (`Extension::withManualMigrations()`)
- `readonly int|null $runId`: the run of the last attempt at the migration on the target; null for a baseline and where no row is kept
- `readonly DateTimeImmutable|null $startTime`: when the last attempt began, or when a baseline recorded it; null where no row is kept
- `readonly DateTimeImmutable|null $finishTime`: when it was applied, paused or failed last, or when a baseline recorded it; null while an attempt runs and where no row is kept
- `readonly int|null $durationMilliseconds`: how long the last attempt ran, 0 while it runs and for a baseline; null where no row is kept
- `readonly `[`Reason`](../values/reason.md)`|null $error`: why the last attempt failed; null where it did not fail
- `readonly `[`Reason`](../values/reason.md)`|null $validationError`: why a migrate run refuses the extension over the migration: its file is gone, cannot be read, or changed after a versioned migration was applied; null where it does not
- `readonly list<`[`MigrationId`](../values/migration-id.md)`> $earlyDependents`: the migrations of other extensions that were asked to wait for this one (`Extension::withDependents()`) and were applied before it, on the target or below it
- `readonly int $registeringSiteId`: the site whose code registers the extension as it is told here: the site of the process in its own status, and in that of the network (`StatusReader::networkStatus()`) the lowest that registers it and does not refuse it, and one that is blocked or did not answer the last time only where there is no other
