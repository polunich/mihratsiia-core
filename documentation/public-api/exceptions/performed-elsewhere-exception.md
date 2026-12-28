# `PerformedElsewhereException`

`Polunich\Mihratsiia\Core\Job\Domain\Sites\PerformedElsewhereException`

another process performs the job, or a step of it is under way in one, so this process neither steps the job nor performs it meanwhile

`final class PerformedElsewhereException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `PERFORMED = 'platform/job performed elsewhere'`: another process performs the job: `job`
- `STEP_UNDER_WAY = 'platform/job step under way'`: a step of the job began in another process and did not end yet: `job`, and `seconds`, after which one that never ends is taken for gone

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
