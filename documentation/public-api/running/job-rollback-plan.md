# `JobRollbackPlan`

`Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackPlan`

what a rollback of a whole job would do, read without undoing anything. the rollback checks everything again as it runs

`final readonly class JobRollbackPlan`

## properties

- `readonly list<`[`RollbackPlan`](../running/rollback-plan.md)`> $plans`: one for each run and each site it left a migration on, then for the runs that left one above the sites, in the order the rollback takes them; none where nothing is left to undo
- `readonly array<int, `[`Reason`](../values/reason.md)`> $unreachedReasons`: why the plan of a site could not be read, by its id

## methods

### `isRefused()`

```php
isRefused(): bool
```

whether something keeps the rollback from undoing the whole job: a refusal of a plan, or a site whose plan is not known. a rollback started over it undoes what comes before that and stops there
