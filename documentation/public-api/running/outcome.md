# `Outcome`

`Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Outcomes\Outcome`

one migration on one target in a run: what happened, how long it took, what it logged and, for a failure, why

`final readonly class Outcome`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)` $target`
- `readonly `[`Result`](../running/result.md)` $result`
- `readonly int $durationMilliseconds`
- `readonly `[`Reason`](../values/reason.md)`|null $error`
- `readonly list<string> $messages`
