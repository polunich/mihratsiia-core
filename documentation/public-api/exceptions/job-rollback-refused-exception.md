# `JobRollbackRefusedException`

`Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\Job\JobRollbackRefusedException`

a rollback of a whole job refused before the next job of it started

`final class JobRollbackRefusedException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `NOT_ENDED = 'migration/job to roll back not ended'`: the job did not end: performed on, it would apply again what the rollback undid. `job`
- `HELD_BACK = 'migration/job to roll back held back'`: what is left of the job cannot be undone whole: `job`, `refusalCount`, the refusals of its plan, and `unreachedSiteCount`, the sites whose part of the plan could not be read

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
- `readonly `[`JobRollbackPlan`](../running/job-rollback-plan.md)`|null $plan`: what holds the rollback back; null where the job did not end
