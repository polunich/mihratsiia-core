# `StepRecord`

`Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\StepRecord`

what one step of a job came to: the job as the step left it, the site it served and what is to do next

`final readonly class StepRecord`

## properties

- `readonly `[`JobRecord`](../jobs/job-record.md)` $job`
- `readonly int|null $siteId`: the site the step served, null where none was free to serve
- `readonly `[`JobSiteState`](../jobs/job-site-state.md)`|null $siteState`
- `readonly `[`Conclusion`](../jobs/conclusion.md)`|null $siteConclusion`: the gravest of what the calls of the site came to; null where the step served none
- `readonly bool $callsAgain`: whether the work on the site was not done: a later step calls the site again
- `readonly bool $hasSitesLeft`: whether a site of the job is still to be served or called again
- `readonly `[`Reason`](../values/reason.md)`|null $reason`: why no process of the site served the call, why the site was left incomplete, or why the job stopped
