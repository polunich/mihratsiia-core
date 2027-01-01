# `RollbackPlan`

`Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollbackPlan`

what a rollback would do, read without undoing anything: the migrations it would undo, and its refusals, any of which keeps it from undoing them all. the rollback checks everything again as it runs

`final readonly class RollbackPlan`

## properties

- `readonly `[`RunId`](../values/run-id.md)`|null $undoneRunId`: the migrate run it would undo, null where it finds none
- `readonly list<`[`AppliedMigration`](../running/applied-migration.md)`> $migrations`: the versioned migrations the run applied that are applied still, in the order the rollback takes them, the last applied first, those refused included
- `readonly list<`[`Refusal`](../running/refusal.md)`> $refusals`
