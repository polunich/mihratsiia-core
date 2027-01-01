# `OutcomeRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\OutcomeRecord`

what one migration came to in a run, as the history keeps it, read once, as the REST API and WP-CLI show it

`final readonly class OutcomeRecord`

## properties

- `readonly int $runId`: the run it is an outcome of
- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)`|null $target`: where the migration ran; null where the run changed every target that recorded the migration, as a repair that realigns it does
- `readonly int|null $targetCount`: how many targets the run changed where `$target` is null; null where it names one, and for a run of a version of the core below 1.0.0-rc.3, which counted none
- `readonly `[`Result`](../running/result.md)` $result`
- `readonly int $durationMilliseconds`: how long the migration ran
- `readonly `[`Reason`](../values/reason.md)`|null $error`: why the migration failed; null where it did not fail
- `readonly list<string> $messages`: the lines the migration logged
