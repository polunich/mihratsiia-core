# `RunRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\RunRecord`

a run as the history keeps it, read once: what it did to the ledger, where it ran, the job it was a step of, who asked, where it stands and what it came to, as the REST API and WP-CLI show it

`final readonly class RunRecord`

## properties

- `readonly int $id`
- `readonly `[`RunKind`](../history/run-kind.md)` $kind`
- `readonly int $networkId`: the network of the site as the run began; 1 on a single site
- `readonly int $siteId`: the site whose process executed it
- `readonly int $jobId`: the job it was a step of
- `readonly int|null $undoneRunId`: the migrate run a rollback undid; null for a run of every other kind
- `readonly `[`EntryPoint`](../jobs/entry-point.md)` $entryPoint`
- `readonly `[`Trigger`](../jobs/trigger.md)`|null $trigger`: what made the core run on its own; null where an operator or code asked
- `readonly int $userId`: who asked, 0 for no one
- `readonly string|null $userName`: the name wordpress shows for who asked; null for no one and for a user deleted since
- `readonly `[`RunState`](../history/run-state.md)` $state`
- `readonly `[`Conclusion`](../jobs/conclusion.md)`|null $conclusion`: an error where a migration failed, a warning where the run refused an extension or a migration, a success otherwise; null for a run that did not finish, as the three counts are
- `readonly int|null $changedCount`: what the run changed
- `readonly int|null $failedCount`: the migrations that failed, or whose undoing did
- `readonly int|null $refusalCount`: the extensions and migrations it refused
- `readonly bool|null $isComplete`: false where a time limit stopped a migrate run before everything it had to was done; null for a run of every other kind and for one that did not finish
- `readonly list<`[`Refusal`](../running/refusal.md)`> $refusals`: the extensions and migrations it refused, each with the kinds of target it kept a migration from being applied on (`Refusal::$targetKinds`)
- `readonly DateTimeImmutable $startTime`
- `readonly DateTimeImmutable|null $finishTime`: when it finished; null while it runs, and where it was abandoned
